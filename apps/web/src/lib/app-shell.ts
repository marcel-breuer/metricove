import type { AuthUser } from '#lib/auth';
import { MEASUREMENT_UNITS } from '#lib/measurement-units';

export type ModuleCapability = 'view' | 'create' | 'edit' | 'manage';

export type AvailableModule = {
	key: string;
	label: string;
	description: string;
	capabilities: Record<ModuleCapability, boolean>;
};

export function moduleAccessLabel(capabilities: AvailableModule['capabilities']): string {
	if (capabilities.manage) return 'Full access';
	if (capabilities.edit) return 'Can edit';
	if (capabilities.create) return 'Can add';
	return 'Read only';
}

export type AppShellContext = {
	get currentUser(): AuthUser | null;
	get measurementUnits(): string[];
	get modules(): AvailableModule[];
	get loading(): boolean;
	refresh(): Promise<void>;
};

export const APP_SHELL_CONTEXT = 'metricove-app-shell';
