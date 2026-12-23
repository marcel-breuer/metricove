import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

export async function assertPageRendered(page: Page, title?: string): Promise<void> {
	await expect(page.getByRole('heading', { level: 1, name: title, exact: true }).first()).toBeVisible();
	await expect(page.getByText('Your session is unavailable')).toHaveCount(0);
	await expect(page.getByRole('heading', { level: 1, name: /^(500|404)$/ })).toHaveCount(0);
}

export async function assertAxe(page: Page, scope?: string): Promise<void> {
	const axe = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']);
	if (scope) axe.include(scope);
	const { violations } = await axe.analyze();
	expect(violations.filter(({ impact }) => impact === 'serious' || impact === 'critical')
		.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
}

export async function assertReflow(page: Page): Promise<void> {
	const overflow = await page.evaluate(() => {
		const { scrollWidth, clientWidth } = document.documentElement;
		const candidates = scrollWidth > clientWidth ? [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > clientWidth + 1).slice(0, 20).map(el => [el.tagName, el.getAttribute('class'), Math.round(el.getBoundingClientRect().right)]) : [];
		return { scrollWidth, clientWidth, candidates };
	});
	expect(overflow.scrollWidth, JSON.stringify(overflow)).toBeLessThanOrEqual(overflow.clientWidth);

	const main = page.getByRole('main');
	await expect(main).toBeVisible();
	const heading = main.getByRole('heading', { level: 1 }).first();
	await heading.scrollIntoViewIfNeeded();
	await expect(heading).toBeInViewport();

	// Cover header actions and the shared primary button variant, including links styled as buttons.
	const dialog = page.getByRole('dialog');
	const actionRoot = await dialog.count() > 0 ? dialog : main;
	const issues = await actionRoot.locator('header :is(button, a[href]), :is(button, a[href]).bg-primary').evaluateAll((nodes) => {
		const actions = nodes.filter((node): node is HTMLElement =>
			node instanceof HTMLElement && node.checkVisibility({ visibilityProperty: true }) && node.getClientRects().length > 0
		);

		return actions.flatMap((action) => {
			action.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
			const { left, right, top, bottom } = action.getBoundingClientRect();
			const label = (action.getAttribute('aria-label') ?? action.textContent?.trim()) || action.outerHTML;
			const problems = [];
			if (left < -0.5 || right > document.documentElement.clientWidth + 0.5 ||
				action.scrollWidth > action.clientWidth + 1 || action.scrollHeight > action.clientHeight + 1) {
				problems.push('clipped');
			}
			const hit = document.elementFromPoint((left + right) / 2, (top + bottom) / 2);
			// A browser may hit through a disabled control with pointer-events: none.
			if (!action.matches(':disabled, [aria-disabled="true"]') && !action.contains(hit)) problems.push('obscured');
			if (actions.some((other) => {
				if (action === other) return false;
				const box = other.getBoundingClientRect();
				return Math.min(right, box.right) - Math.max(left, box.left) > 1 &&
					Math.min(bottom, box.bottom) - Math.max(top, box.top) > 1;
			})) problems.push('overlaps another action');
			return problems.map((problem) => ({ label, problem }));
		});
	});
	expect(issues).toEqual([]);
}

const controlRoles = new Set([
	'button', 'checkbox', 'combobox', 'disclosuretriangle', 'link', 'listbox', 'menuitem', 'menuitemcheckbox',
	'menuitemradio', 'option', 'radio', 'searchbox', 'slider', 'spinbutton', 'switch', 'tab', 'textbox'
]);

export async function assertAccessibilityTree(page: Page): Promise<void> {
	const session = await page.context().newCDPSession(page);
	const { nodes } = await session.send('Accessibility.getFullAXTree');
	await session.detach();
	const nodesById = new Map(nodes.map((node) => [node.nodeId, node]));
	const exposed = [];
	const queue = nodes.slice(0, 1);
	while (queue.length) {
		const node = queue.pop()!;
		if (!node.ignored) exposed.push(node);
		for (const id of [...(node.childIds ?? [])].reverse()) {
			const child = nodesById.get(id);
			if (child) queue.push(child);
		}
	}
	const headings = exposed.filter((node) => node.role?.value === 'heading');
	const levels = headings.map((node) => Number(node.properties?.find(({ name }) => name === 'level')?.value.value));
	expect(levels.filter((level) => level === 1), 'one level-one heading').toHaveLength(1);
	expect(levels[0], 'heading levels start at one').toBe(1);
	expect(headings.filter((_, index) => index > 0 && levels[index] > levels[index - 1] + 1)
		.map((node) => node.name?.value), 'headings which skip a level').toEqual([]);
	expect(exposed.filter((node) => node.role?.value === 'main')).toHaveLength(1);

	const interactive = exposed.filter((node) =>
		controlRoles.has(String(node.role?.value).toLowerCase()) ||
		node.role?.value === 'navigation' ||
		// Chromium exposes the inner parts of native date inputs as unnamed editable generic nodes; the input itself is named.
		(node.role?.value !== 'generic' && node.properties?.some(({ name, value }) => name === 'editable' && value.value !== false))
	);
	expect(interactive.filter((node) => !String(node.name?.value ?? '').trim())
		.map((node) => node.role?.value), 'unnamed landmarks or interactive elements').toEqual([]);

	// A placeholder can provide a last-resort AX name but disappears when the field is filled.
	expect(interactive.filter((node) => node.name?.sources?.some((source) =>
		source.attribute === 'placeholder' && !source.superseded && !source.invalid
	)).map((node) => node.name?.value), 'controls named only by a placeholder').toEqual([]);
}
