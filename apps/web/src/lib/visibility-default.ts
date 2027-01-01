export type ContentVisibility = 'private' | 'household';

export function defaultVisibility(canCreateShared: boolean): ContentVisibility {
	return canCreateShared ? 'household' : 'private';
}
