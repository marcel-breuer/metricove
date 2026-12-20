import { writable } from 'svelte/store';
import { apiRequest } from '#lib/api-client';

export type NotificationItem = {
	id: number;
	source: string;
	module: string;
	title_key: string;
	title_params: Record<string, string>;
	subject_id: string | null;
	read_at: string | null;
	created_at: string;
};
export const NOTIFICATION_SOURCES = ['reminder', 'task_due', 'task_assigned', 'mcp_approval'] as const;
export type NotificationSource = (typeof NOTIFICATION_SOURCES)[number];
export type NotificationChannel = 'in_app' | 'email' | 'both' | 'off';
export type NotificationPreferences = Record<NotificationSource, NotificationChannel>;
export const NOTIFICATION_CHANNELS: readonly NotificationChannel[] = ['in_app', 'email', 'both', 'off'];

export const notificationSourceLabels: Record<NotificationSource, string> = {
	reminder: 'Reminders',
	task_due: 'Tasks that are due',
	task_assigned: 'Task assignments',
	mcp_approval: 'Pending MCP approvals'
};
export const notificationChannelLabels: Record<NotificationChannel, string> = {
	in_app: 'In app',
	email: 'Email',
	both: 'In app and email',
	off: 'Off'
};

export const unreadCount = writable(0);

export async function refreshUnreadCount(): Promise<void> {
	try {
		const response = await apiRequest<{ unread_count: number }>('/api/notifications/unread-count');
		unreadCount.set(response.unread_count);
	} catch {
		// The shell stays usable when the count is unavailable.
	}
}

export type NotificationPage = { notifications: NotificationItem[]; hasMore: boolean };

export async function fetchNotifications(page = 1): Promise<NotificationPage> {
	const result = await apiRequest<{ notifications: NotificationItem[]; meta: { current_page: number; last_page: number } }>(
		`/api/notifications?page=${page}`
	);
	return { notifications: result.notifications, hasMore: result.meta.current_page < result.meta.last_page };
}

export async function markNotificationRead(id: number): Promise<void> {
	await apiRequest(`/api/notifications/${id}/read`, 'POST', {});
	await refreshUnreadCount();
}

export async function markAllNotificationsRead(): Promise<void> {
	await apiRequest('/api/notifications/read-all', 'POST', {});
	await refreshUnreadCount();
}

export async function fetchNotificationPreferences(): Promise<NotificationPreferences> {
	const result = await apiRequest<{ preferences: NotificationPreferences }>(
		'/api/notifications/preferences',
		'GET',
		undefined,
		'Notification preferences could not be loaded.'
	);
	return result.preferences;
}

export async function saveNotificationPreferences(preferences: NotificationPreferences): Promise<NotificationPreferences> {
	const result = await apiRequest<{ preferences: NotificationPreferences }>(
		'/api/notifications/preferences',
		'PUT',
		{ preferences },
		'Notification preferences could not be saved.'
	);
	return result.preferences;
}
