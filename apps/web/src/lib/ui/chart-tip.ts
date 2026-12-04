let tooltip: HTMLDivElement | undefined;
let active: SVGElement | undefined;

function hide() {
	if (tooltip) tooltip.hidden = true;
	active = undefined;
}

function show(node: SVGElement, text: string) {
	if (typeof document === 'undefined') return;
	if (!tooltip) {
		tooltip = document.createElement('div');
		tooltip.setAttribute('role', 'tooltip');
		Object.assign(tooltip.style, {
			position: 'fixed', zIndex: '2147483647', pointerEvents: 'none', whiteSpace: 'pre-line',
			padding: '0.5rem 0.75rem', border: '1px solid var(--border)', borderRadius: '0.5rem',
			background: 'var(--popover)', color: 'var(--popover-foreground)', boxShadow: '0 8px 24px rgb(0 0 0 / 0.2)',
			font: '500 0.875rem/1.35 var(--font-sans)', maxWidth: 'min(20rem, calc(100vw - 1rem))'
		});
		document.body.append(tooltip);
	}
	active = node;
	tooltip.textContent = text;
	tooltip.hidden = false;
	const rect = node.getBoundingClientRect();
	const tip = tooltip.getBoundingClientRect();
	tooltip.style.left = `${Math.max(8, Math.min(innerWidth - tip.width - 8, rect.left + rect.width / 2 - tip.width / 2))}px`;
	tooltip.style.top = `${Math.max(8, Math.min(innerHeight - tip.height - 8, rect.top - tip.height - 8))}px`;
}

export function chartTip(node: SVGElement, text: string) {
	node.setAttribute('tabindex', '0');
	node.setAttribute('role', 'img');
	node.setAttribute('aria-label', text);
	const enter = () => show(node, text);
	const leave = () => { if (active === node) hide(); };
	const keydown = (event: KeyboardEvent) => { if (event.key === 'Escape') hide(); };
	const reposition = () => { if (active === node) show(node, text); };
	node.addEventListener('pointerenter', enter);
	node.addEventListener('focus', enter);
	node.addEventListener('pointerleave', leave);
	node.addEventListener('blur', leave);
	node.addEventListener('keydown', keydown);
	window.addEventListener('scroll', hide, true);
	return {
		update(next: string) { text = next; node.setAttribute('aria-label', text); if (active === node) show(node, text); },
		destroy() {
			node.removeEventListener('pointerenter', enter); node.removeEventListener('focus', enter);
			node.removeEventListener('pointerleave', leave); node.removeEventListener('blur', leave);
			node.removeEventListener('keydown', keydown); window.removeEventListener('scroll', hide, true);
			leave(); node.removeAttribute('tabindex'); node.removeAttribute('role'); node.removeAttribute('aria-label');
			if (tooltip?.hidden) { tooltip.remove(); tooltip = undefined; }
		}
	};
}
