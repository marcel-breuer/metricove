import { apiRequest } from '#lib/api-client';

export type McpActivityType = 'read' | 'write';
export type McpActivityResult = 'success' | 'denied' | 'error';
export type McpActivityRow = {
	id: number;
	mcp_access_token_id: number;
	tool_name: string;
	module: string;
	type: McpActivityType;
	result: McpActivityResult;
	created_at: string;
};
export type McpActivityPage = { data: McpActivityRow[]; current_page: number; last_page: number; total: number };

export function getMcpActivity(filters: { token?: number; module?: string; type?: McpActivityType; page?: number }): Promise<McpActivityPage> {
	const query = new URLSearchParams();
	for (const [key, value] of Object.entries(filters)) if (value !== undefined && value !== '') query.set(key, String(value));
	return apiRequest<McpActivityPage>(`/api/profile/mcp/activity?${query}`);
}

export function saveMcpActivityRetention(retention_days: number): Promise<{ retention_days: number }> {
	return apiRequest('/api/admin/settings/mcp-activity-retention', 'PATCH', { retention_days });
}
