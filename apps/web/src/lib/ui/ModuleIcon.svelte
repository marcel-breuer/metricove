<script lang="ts">
	import Activity from '@lucide/svelte/icons/activity';
	import Bell from '@lucide/svelte/icons/bell';
	import BookOpen from '@lucide/svelte/icons/book-open';
	import Bot from '@lucide/svelte/icons/bot';
	import CalendarDays from '@lucide/svelte/icons/calendar-days';
	import CarFront from '@lucide/svelte/icons/car-front';
	import ChartNoAxesCombined from '@lucide/svelte/icons/chart-no-axes-combined';
	import CircleHelp from '@lucide/svelte/icons/circle-help';
	import Code2 from '@lucide/svelte/icons/code-2';
	import House from '@lucide/svelte/icons/house';
	import Leaf from '@lucide/svelte/icons/leaf';
	import ListChecks from '@lucide/svelte/icons/list-checks';
	import Mail from '@lucide/svelte/icons/mail';
	import NotebookPen from '@lucide/svelte/icons/notebook-pen';
	import PackageSearch from '@lucide/svelte/icons/package-search';
	import PanelsTopLeft from '@lucide/svelte/icons/panels-top-left';
	import ReceiptText from '@lucide/svelte/icons/receipt-text';
	import Settings2 from '@lucide/svelte/icons/settings-2';
	import ShoppingBasket from '@lucide/svelte/icons/shopping-basket';
	import UserRound from '@lucide/svelte/icons/user-round';
	import UsersRound from '@lucide/svelte/icons/users-round';
	import Zap from '@lucide/svelte/icons/zap';

	type Props = { name: string; class?: string };
	let { name, class: className = 'size-5' }: Props = $props();

	const icons = {
		tracking: Activity,
		utilities: Zap,
		vehicles: CarFront,
		recipes: BookOpen,
		meal_planning: CalendarDays,
		shopping: ShoppingBasket,
		ingredients: Leaf,
		tasks: ListChecks,
		notes: NotebookPen,
		analytics: ChartNoAxesCombined,
		receipts: ReceiptText,
		overview: House,
		core: House,
		reminders: Bell,
		mcp: Code2,
		members: UsersRound,
		modules: PanelsTopLeft,
		settings: Settings2,
		invitations: Mail,
		assistant: Bot,
		profile: UserRound,
		pantry: PackageSearch
	};

	const Icon = $derived(icons[name as keyof typeof icons] ?? CircleHelp);
</script>

<Icon class="{className} shrink-0" strokeWidth={1.7} aria-hidden="true" />
