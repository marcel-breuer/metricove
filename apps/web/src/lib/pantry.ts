import type { ShoppingList } from './shopping';

export type PantryVisibility = 'private' | 'household';
export type PantryExpiryStatus = 'expired' | 'today' | 'soon' | 'later' | 'none';

export function pantryStatTone(count: number, activeTone: 'warning' | 'danger'): 'neutral' | 'warning' | 'danger' {
	return count > 0 ? activeTone : 'neutral';
}

export function isPantryLowStock(quantity: string, minQuantity: string | null): boolean {
	if (minQuantity === null) return false;
	return scaled(quantity) < scaled(minQuantity);
}

export function pantryMissingQuantity(quantity: string, minQuantity: string | null): string | null {
	if (minQuantity === null) return null;
	const missing = scaled(minQuantity) - scaled(quantity);
	if (missing <= 0n) return null;
	return `${missing / 1000n}.${String(missing % 1000n).padStart(3, '0')}`;
}

function scaled(value: string): bigint {
	const [whole, fraction = ''] = value.split('.');
	return BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));
}

export type PantryItem = {
	id: number;
	ingredient_id?: number | null;
	name: string;
	quantity: string;
	min_quantity: string | null;
	is_low_stock: boolean;
	unit: string;
	location: string | null;
	best_before_on: string | null;
	expiry_status: PantryExpiryStatus;
	days_until_best_before: number | null;
	visibility: PantryVisibility;
	is_private: boolean;
	version: number;
	can_edit: boolean;
	created_at: string | null;
	updated_at: string | null;
};
export type PantryMovement = {
	id: number;
	type: 'initial' | 'adjustment';
	quantity_before: string;
	quantity_delta: string;
	quantity_after: string;
	unit: string;
	note: string | null;
	created_at: string | null;
};

export type PantryItemsResponse = { items: PantryItem[] };
export type PantryMovementsResponse = { movements: PantryMovement[] };
export type PantryResponse = {
	message?: string;
	item?: PantryItem;
	items?: PantryItem[];
	lists?: ShoppingList[];
	added?: boolean;
	movement?: PantryMovement;
	movements?: PantryMovement[];
	errors?: Record<string, string[]>;
};
