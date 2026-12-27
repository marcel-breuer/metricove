<script lang="ts">
	import { FileText, Image } from '@lucide/svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import { formatDate, t } from '#lib/i18n';
	import { formatCurrency } from '#lib/number-format';
	import type { ReceiptDocument } from '#lib/receipts';

	let { receipt }: { receipt: ReceiptDocument } = $props();
	const isImage = $derived(receipt.mime_type.startsWith('image/'));
	const fileType = $derived(receipt.mime_type === 'application/pdf' ? 'PDF' : isImage ? 'Image' : 'Document');
	const targetLabel = $derived(
		receipt.target_type === 'vehicle'
			? 'Vehicle cost'
			: receipt.target_type === 'finance'
				? 'Linked expense'
				: receipt.target_linked
					? 'Target entry unavailable'
					: 'Archived only'
	);
</script>

<div class="grid min-w-0 items-center gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-6">
	<div class="flex min-w-0 items-start gap-3">
		<span class="grid size-11 shrink-0 place-items-center rounded-xl bg-surface-inset text-ink-secondary" aria-hidden="true">
			{#if isImage}<Image class="size-5" strokeWidth={1.7} />{:else}<FileText class="size-5" strokeWidth={1.7} />{/if}
		</span>
		<div class="min-w-0">
			<div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
				<p class="min-w-0 break-words font-semibold text-ink">{receipt.merchant ?? $t('Invoice')}</p>
				<span class="text-xs text-ink-secondary">{$t('Reviewed')}</span>
			</div>
			<p class="mt-1 break-words text-sm text-ink-muted">{formatDate(receipt.invoice_date)} · {$t(targetLabel)} · {$t(fileType)}</p>
			<Badge class="mt-2 border-line-strong px-2.5 py-1 text-ink-secondary font-normal leading-4 whitespace-normal">{$t(receipt.shared_with_household ? 'Shared with household' : 'Private')}</Badge>
		</div>
	</div>
	<div class="min-w-0 text-right">
		<p class="text-xs text-ink-muted">{$t('Total amount')}</p>
		<p class="mt-1 break-words text-xl font-semibold tabular-nums text-ink">{formatCurrency(receipt.amount, receipt.currency)}</p>
	</div>
</div>
