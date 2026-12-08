CREATE TABLE IF NOT EXISTS "migrations"(
  "id" integer primary key autoincrement not null,
  "migration" varchar not null,
  "batch" integer not null
);
CREATE TABLE IF NOT EXISTS "users"(
  "id" integer primary key autoincrement not null,
  "name" varchar not null,
  "email" varchar not null,
  "email_verified_at" datetime,
  "password" varchar not null,
  "remember_token" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  "is_admin" tinyint(1) not null default '0',
  "is_active" tinyint(1) not null default '1',
  "ai_context_enabled" tinyint(1) not null default '1',
  "language" varchar not null default 'en',
  "number_locale" varchar not null default 'en-US',
  "default_currency" varchar not null default 'EUR',
  "currency_display" varchar not null default 'code',
  "reminder_email_enabled" tinyint(1) not null default '0',
  "reminder_lead_days" integer not null default '3',
  "reminder_sources" text not null default '{"finance":true,
  "vehicles":true,
  "utilities":true,
  "pantry":true}', "recipe_units" text
);
CREATE UNIQUE INDEX "users_email_unique" on "users"("email");
CREATE TABLE IF NOT EXISTS "password_reset_tokens"(
  "email" varchar not null,
  "token" varchar not null,
  "created_at" datetime,
  primary key("email")
);
CREATE TABLE IF NOT EXISTS "sessions"(
  "id" varchar not null,
  "user_id" integer,
  "ip_address" varchar,
  "user_agent" text,
  "payload" text not null,
  "last_activity" integer not null,
  primary key("id")
);
CREATE INDEX "sessions_user_id_index" on "sessions"("user_id");
CREATE INDEX "sessions_last_activity_index" on "sessions"("last_activity");
CREATE TABLE IF NOT EXISTS "cache"(
  "key" varchar not null,
  "value" text not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_expiration_index" on "cache"("expiration");
CREATE TABLE IF NOT EXISTS "cache_locks"(
  "key" varchar not null,
  "owner" varchar not null,
  "expiration" integer not null,
  primary key("key")
);
CREATE INDEX "cache_locks_expiration_index" on "cache_locks"("expiration");
CREATE TABLE IF NOT EXISTS "jobs"(
  "id" integer primary key autoincrement not null,
  "queue" varchar not null,
  "payload" text not null,
  "attempts" integer not null,
  "reserved_at" integer,
  "available_at" integer not null,
  "created_at" integer not null
);
CREATE INDEX "jobs_queue_index" on "jobs"("queue");
CREATE TABLE IF NOT EXISTS "job_batches"(
  "id" varchar not null,
  "name" varchar not null,
  "total_jobs" integer not null,
  "pending_jobs" integer not null,
  "failed_jobs" integer not null,
  "failed_job_ids" text not null,
  "options" text,
  "cancelled_at" integer,
  "created_at" integer not null,
  "finished_at" integer,
  primary key("id")
);
CREATE TABLE IF NOT EXISTS "failed_jobs"(
  "id" integer primary key autoincrement not null,
  "uuid" varchar not null,
  "connection" varchar not null,
  "queue" varchar not null,
  "payload" text not null,
  "exception" text not null,
  "failed_at" datetime not null default CURRENT_TIMESTAMP
);
CREATE INDEX "failed_jobs_connection_queue_failed_at_index" on "failed_jobs"(
  "connection",
  "queue",
  "failed_at"
);
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs"("uuid");
CREATE TABLE IF NOT EXISTS "household_settings"(
  "id" integer not null default '1',
  "setup_completed_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  "ai_provider" varchar,
  "ai_base_url" varchar,
  "ai_model" varchar,
  "ai_api_key" text,
  "ai_external_provider" tinyint(1),
  "ip_allowlist" text,
  primary key("id")
);
CREATE TRIGGER household_settings_singleton_id_insert
BEFORE INSERT ON household_settings
WHEN NEW.id != 1
BEGIN
    SELECT RAISE(ABORT, 'household_settings id must be 1');
END;
CREATE TRIGGER household_settings_singleton_id_update
BEFORE UPDATE OF id ON household_settings
WHEN NEW.id != 1
BEGIN
    SELECT RAISE(ABORT, 'household_settings id must be 1');
END;
CREATE UNIQUE INDEX users_email_normalized_unique ON users(LOWER(TRIM(email)));
CREATE TABLE IF NOT EXISTS "invitations"(
  "id" integer primary key autoincrement not null,
  "email" varchar not null,
  "token_hash" varchar not null,
  "invited_by" integer,
  "expires_at" datetime not null,
  "accepted_at" datetime,
  "revoked_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("invited_by") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "invitations_token_hash_unique" on "invitations"(
  "token_hash"
);
CREATE UNIQUE INDEX invitations_pending_email_normalized_unique
ON invitations(
  LOWER(TRIM(email))
)
WHERE accepted_at IS NULL AND revoked_at IS NULL;
CREATE TABLE IF NOT EXISTS "household_audit_events"(
  "id" integer primary key autoincrement not null,
  "actor_user_id" integer,
  "subject_user_id" integer not null,
  "action" varchar not null,
  "details" text,
  "created_at" datetime not null default CURRENT_TIMESTAMP
);
CREATE INDEX "household_audit_events_created_at_id_index" on "household_audit_events"(
  "created_at",
  "id"
);
CREATE INDEX "household_audit_events_actor_user_id_index" on "household_audit_events"(
  "actor_user_id"
);
CREATE INDEX "household_audit_events_subject_user_id_index" on "household_audit_events"(
  "subject_user_id"
);
CREATE TABLE IF NOT EXISTS "module_states"(
  "module_key" varchar not null,
  "is_enabled" tinyint(1) not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  primary key("module_key")
);
CREATE TABLE IF NOT EXISTS "module_user_permissions"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "module_key" varchar not null,
  "can_view" tinyint(1) not null default '0',
  "can_create" tinyint(1) not null default '0',
  "can_edit" tinyint(1) not null default '0',
  "can_manage" tinyint(1) not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "module_user_permissions_user_id_module_key_unique" on "module_user_permissions"(
  "user_id",
  "module_key"
);
CREATE INDEX "module_user_permissions_module_key_user_id_index" on "module_user_permissions"(
  "module_key",
  "user_id"
);
CREATE TABLE IF NOT EXISTS "resource_user_permissions"(
  "id" integer primary key autoincrement not null,
  "resource_type" varchar not null,
  "resource_id" integer not null,
  "user_id" integer not null,
  "capability" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "resource_user_permissions_resource_type_resource_id_index" on "resource_user_permissions"(
  "resource_type",
  "resource_id"
);
CREATE UNIQUE INDEX "resource_user_permissions_unique" on "resource_user_permissions"(
  "resource_type",
  "resource_id",
  "user_id",
  "capability"
);
CREATE INDEX "resource_user_permissions_user_id_capability_index" on "resource_user_permissions"(
  "user_id",
  "capability"
);
CREATE TABLE IF NOT EXISTS "tracker_definitions"(
  "id" integer primary key autoincrement not null,
  "created_by_user_id" integer,
  "owner_user_id" integer,
  "name" varchar not null,
  "description" varchar,
  "is_private" tinyint(1) not null default '1',
  "schema_version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("created_by_user_id") references "users"("id") on delete set null,
  foreign key("owner_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "tracker_definitions_is_private_owner_user_id_index" on "tracker_definitions"(
  "is_private",
  "owner_user_id"
);
CREATE TABLE IF NOT EXISTS "tracker_fields"(
  "id" integer primary key autoincrement not null,
  "tracker_definition_id" integer not null,
  "field_key" varchar not null,
  "label" varchar not null,
  "data_type" varchar not null,
  "unit" varchar,
  "is_required" tinyint(1) not null default '0',
  "minimum" numeric,
  "maximum" numeric,
  "sort_order" integer not null default '0',
  "created_version" integer not null default '1',
  "retired_version" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("tracker_definition_id") references "tracker_definitions"("id") on delete cascade
);
CREATE UNIQUE INDEX "tracker_fields_tracker_definition_id_field_key_unique" on "tracker_fields"(
  "tracker_definition_id",
  "field_key"
);
CREATE INDEX "tracker_fields_active_order_index" on "tracker_fields"(
  "tracker_definition_id",
  "retired_version",
  "sort_order"
);
CREATE TABLE IF NOT EXISTS "tracker_schema_revisions"(
  "id" integer primary key autoincrement not null,
  "tracker_definition_id" integer not null,
  "changed_by_user_id" integer,
  "version" integer not null,
  "schema_snapshot" text not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("tracker_definition_id") references "tracker_definitions"("id") on delete cascade,
  foreign key("changed_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "tracker_schema_revisions_tracker_definition_id_version_unique" on "tracker_schema_revisions"(
  "tracker_definition_id",
  "version"
);
CREATE TABLE IF NOT EXISTS "tracker_entries"(
  "id" integer primary key autoincrement not null,
  "tracker_definition_id" integer not null,
  "owner_user_id" integer not null,
  "schema_version" integer not null,
  "recorded_at" datetime not null,
  "note" text,
  "created_at" datetime,
  "updated_at" datetime,
  "attachment_path" varchar,
  "attachment_name" varchar,
  "attachment_mime" varchar,
  "attachment_size" integer,
  foreign key("tracker_definition_id") references "tracker_definitions"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "tracker_entries_history_index" on "tracker_entries"(
  "tracker_definition_id",
  "recorded_at",
  "id"
);
CREATE INDEX "tracker_entries_owner_user_id_tracker_definition_id_index" on "tracker_entries"(
  "owner_user_id",
  "tracker_definition_id"
);
CREATE TABLE IF NOT EXISTS "tracker_entry_values"(
  "id" integer primary key autoincrement not null,
  "tracker_entry_id" integer not null,
  "tracker_field_id" integer not null,
  "field_key_snapshot" varchar not null,
  "field_label_snapshot" varchar not null,
  "data_type_snapshot" varchar not null,
  "unit_snapshot" varchar,
  "decimal_value" numeric,
  "text_value" text,
  "date_value" date,
  "boolean_value" tinyint(1),
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("tracker_entry_id") references "tracker_entries"("id") on delete cascade,
  foreign key("tracker_field_id") references "tracker_fields"("id") on delete cascade
);
CREATE UNIQUE INDEX "tracker_entry_values_entry_field_unique" on "tracker_entry_values"(
  "tracker_entry_id",
  "tracker_field_id"
);
CREATE INDEX "tracker_entry_values_tracker_field_id_decimal_value_index" on "tracker_entry_values"(
  "tracker_field_id",
  "decimal_value"
);
CREATE TABLE IF NOT EXISTS "utility_meters"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "name" varchar not null,
  "meter_type" varchar not null,
  "unit" varchar not null,
  "description" text,
  "is_private" tinyint(1) not null default '1',
  "alert_threshold" numeric,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "utility_meters_is_private_owner_user_id_index" on "utility_meters"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "utility_meters_meter_type_name_index" on "utility_meters"(
  "meter_type",
  "name"
);
CREATE INDEX "utility_meters_owner_user_id_index" on "utility_meters"(
  "owner_user_id"
);
CREATE INDEX "utility_meters_created_by_user_id_index" on "utility_meters"(
  "created_by_user_id"
);
CREATE TABLE IF NOT EXISTS "utility_readings"(
  "id" integer primary key autoincrement not null,
  "utility_meter_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "reading_date" date not null,
  "value" numeric not null,
  "note" text,
  "photo_path" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("utility_meter_id") references "utility_meters"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "utility_readings_meter_date_unique" on "utility_readings"(
  "utility_meter_id",
  "reading_date"
);
CREATE INDEX "utility_readings_history_index" on "utility_readings"(
  "utility_meter_id",
  "reading_date",
  "id"
);
CREATE INDEX "utility_readings_is_private_owner_user_id_index" on "utility_readings"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "utility_readings_owner_user_id_index" on "utility_readings"(
  "owner_user_id"
);
CREATE INDEX "utility_readings_created_by_user_id_index" on "utility_readings"(
  "created_by_user_id"
);
CREATE TABLE IF NOT EXISTS "vehicles"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "name" varchar not null,
  "make" varchar not null,
  "model" varchar not null,
  "model_year" integer,
  "fuel_type" varchar not null,
  "odometer_unit" varchar not null default 'km',
  "description" varchar,
  "is_private" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "vehicles_is_private_owner_user_id_index" on "vehicles"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "vehicles_make_model_index" on "vehicles"("make", "model");
CREATE INDEX "vehicles_created_by_user_id_index" on "vehicles"(
  "created_by_user_id"
);
CREATE TABLE IF NOT EXISTS "vehicle_odometer_readings"(
  "id" integer primary key autoincrement not null,
  "vehicle_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "reading_date" date not null,
  "value" numeric not null,
  "note" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("vehicle_id") references "vehicles"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "vehicle_odometer_vehicle_date_unique" on "vehicle_odometer_readings"(
  "vehicle_id",
  "reading_date"
);
CREATE INDEX "vehicle_odometer_history_index" on "vehicle_odometer_readings"(
  "vehicle_id",
  "reading_date",
  "id"
);
CREATE INDEX "vehicle_odometer_readings_is_private_owner_user_id_index" on "vehicle_odometer_readings"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "vehicle_odometer_readings_owner_user_id_index" on "vehicle_odometer_readings"(
  "owner_user_id"
);
CREATE TABLE IF NOT EXISTS "vehicle_maintenance_records"(
  "id" integer primary key autoincrement not null,
  "vehicle_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "title" varchar not null,
  "service_type" varchar not null,
  "occurred_on" date not null,
  "odometer_value" numeric,
  "note" text,
  "created_at" datetime,
  "updated_at" datetime,
  "next_due_on" date,
  foreign key("vehicle_id") references "vehicles"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "vehicle_maintenance_history_index" on "vehicle_maintenance_records"(
  "vehicle_id",
  "occurred_on",
  "id"
);
CREATE INDEX "vehicle_maintenance_records_is_private_owner_user_id_index" on "vehicle_maintenance_records"(
  "is_private",
  "owner_user_id"
);
CREATE TABLE IF NOT EXISTS "vehicle_insurance_policies"(
  "id" integer primary key autoincrement not null,
  "vehicle_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "provider" varchar not null,
  "coverage_type" varchar not null,
  "valid_from" date not null,
  "valid_until" date not null,
  "note" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("vehicle_id") references "vehicles"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "vehicle_insurance_expiry_index" on "vehicle_insurance_policies"(
  "vehicle_id",
  "valid_until",
  "id"
);
CREATE INDEX "vehicle_insurance_policies_is_private_owner_user_id_index" on "vehicle_insurance_policies"(
  "is_private",
  "owner_user_id"
);
CREATE TABLE IF NOT EXISTS "vehicle_costs"(
  "id" integer primary key autoincrement not null,
  "vehicle_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "category" varchar not null,
  "amount" numeric not null,
  "currency" varchar not null,
  "period_start" date not null,
  "period_end" date,
  "period" varchar not null default 'once',
  "description" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  "fuel_liters" numeric,
  "fuel_unit_price" numeric,
  "fuel_odometer_value" numeric,
  "fuel_full_tank" tinyint(1) not null default '0',
  "charging_kwh" numeric,
  "charging_unit_price" numeric,
  "charging_odometer_value" numeric,
  "charging_charger_type" varchar,
  "charging_start_soc" integer,
  "charging_end_soc" integer,
  "charging_full_charge" tinyint(1) not null default '0',
  "charging_location" varchar,
  "external_session_id" varchar,
  "invoice_path" varchar,
  "invoice_name" varchar,
  "invoice_mime" varchar,
  foreign key("vehicle_id") references "vehicles"("id") on delete cascade,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "vehicle_costs_period_index" on "vehicle_costs"(
  "vehicle_id",
  "period_start",
  "id"
);
CREATE INDEX "vehicle_costs_is_private_owner_user_id_index" on "vehicle_costs"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "vehicle_costs_currency_category_index" on "vehicle_costs"(
  "currency",
  "category"
);
CREATE UNIQUE INDEX "vehicle_costs_vehicle_id_external_session_id_unique" on "vehicle_costs"(
  "vehicle_id",
  "external_session_id"
);
CREATE TABLE IF NOT EXISTS "finance_categories"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "type" varchar not null,
  "name" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "finance_categories_is_private_owner_user_id_index" on "finance_categories"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "finance_categories_type_name_index" on "finance_categories"(
  "type",
  "name"
);
CREATE TABLE IF NOT EXISTS "finance_recurring_entries"(
  "id" integer primary key autoincrement not null,
  "finance_category_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "type" varchar not null,
  "description" varchar not null,
  "amount" numeric not null,
  "currency" varchar not null,
  "frequency" varchar not null,
  "starts_on" date not null,
  "next_due_on" date,
  "ends_on" date,
  "is_active" tinyint(1) not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("finance_category_id") references "finance_categories"("id") on delete restrict,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "finance_recurring_entries_is_private_owner_user_id_index" on "finance_recurring_entries"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "finance_recurring_entries_is_active_next_due_on_index" on "finance_recurring_entries"(
  "is_active",
  "next_due_on"
);
CREATE TABLE IF NOT EXISTS "finance_budgets"(
  "id" integer primary key autoincrement not null,
  "finance_category_id" integer not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "amount" numeric not null,
  "currency" varchar not null,
  "period_start" date not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("finance_category_id") references "finance_categories"("id") on delete restrict,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "finance_budgets_is_private_owner_user_id_index" on "finance_budgets"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "finance_budgets_period_start_currency_index" on "finance_budgets"(
  "period_start",
  "currency"
);
CREATE TABLE IF NOT EXISTS "financial_transactions"(
  "id" integer primary key autoincrement not null,
  "finance_category_id" integer not null,
  "finance_recurring_entry_id" integer,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "type" varchar not null,
  "description" varchar not null,
  "amount" numeric not null,
  "currency" varchar not null,
  "occurred_on" date not null,
  "recurring_occurrence_on" date,
  "created_at" datetime,
  "updated_at" datetime,
  "payee" varchar,
  foreign key("finance_category_id") references "finance_categories"("id") on delete restrict,
  foreign key("finance_recurring_entry_id") references "finance_recurring_entries"("id") on delete set null,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "financial_transactions_is_private_owner_user_id_index" on "financial_transactions"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "financial_transactions_occurred_on_id_index" on "financial_transactions"(
  "occurred_on",
  "id"
);
CREATE INDEX "financial_transactions_finance_category_id_currency_occurred_on_index" on "financial_transactions"(
  "finance_category_id",
  "currency",
  "occurred_on"
);
CREATE UNIQUE INDEX "finance_recurring_occurrence_unique" on "financial_transactions"(
  "finance_recurring_entry_id",
  "recurring_occurrence_on"
);
CREATE UNIQUE INDEX finance_categories_private_name_unique ON finance_categories(
  owner_user_id,
  type,
  lower(name)
) WHERE is_private = true;
CREATE UNIQUE INDEX finance_categories_shared_name_unique ON finance_categories(
  type,
  lower(name)
) WHERE is_private = false;
CREATE UNIQUE INDEX finance_budgets_private_period_unique ON finance_budgets(
  owner_user_id,
  finance_category_id,
  period_start,
  currency
) WHERE is_private = true;
CREATE UNIQUE INDEX finance_budgets_shared_period_unique ON finance_budgets(
  finance_category_id,
  period_start,
  currency
) WHERE is_private = false;
CREATE TABLE IF NOT EXISTS "recipe_favorites"(
  "recipe_id" integer not null,
  "user_id" integer not null,
  foreign key("recipe_id") references "recipes"("id") on delete cascade,
  foreign key("user_id") references "users"("id") on delete cascade,
  primary key("recipe_id", "user_id")
);
CREATE TABLE IF NOT EXISTS "meal_plan_slots"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "recipe_id" integer,
  "is_private" tinyint(1) not null default '1',
  "scope_key" varchar not null,
  "planned_for" date not null,
  "meal_type" varchar not null,
  "dish_type" varchar not null,
  "dish_name" varchar,
  "servings" integer not null default '2',
  "notes" text,
  "created_at" datetime,
  "updated_at" datetime,
  "source_system" varchar,
  "source_id" varchar,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null,
  foreign key("recipe_id") references "recipes"("id") on delete set null
);
CREATE UNIQUE INDEX "meal_plan_scope_date_meal_unique" on "meal_plan_slots"(
  "scope_key",
  "planned_for",
  "meal_type"
);
CREATE INDEX "meal_plan_slots_planned_for_is_private_owner_user_id_index" on "meal_plan_slots"(
  "planned_for",
  "is_private",
  "owner_user_id"
);
CREATE INDEX "meal_plan_slots_recipe_id_index" on "meal_plan_slots"(
  "recipe_id"
);
CREATE TABLE IF NOT EXISTS "shopping_lists"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "name" varchar not null,
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "shopping_lists_is_private_owner_user_id_index" on "shopping_lists"(
  "is_private",
  "owner_user_id"
);
CREATE INDEX "shopping_lists_updated_at_id_index" on "shopping_lists"(
  "updated_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "shopping_list_events"(
  "id" integer primary key autoincrement not null,
  "shopping_list_id" integer not null,
  "shopping_item_id" integer,
  "actor_user_id" integer,
  "event_type" varchar not null,
  "before_state" text,
  "after_state" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("shopping_list_id") references "shopping_lists"("id") on delete cascade,
  foreign key("shopping_item_id") references "shopping_items"("id") on delete set null,
  foreign key("actor_user_id") references "users"("id") on delete set null
);
CREATE INDEX "shopping_list_events_shopping_list_id_created_at_id_index" on "shopping_list_events"(
  "shopping_list_id",
  "created_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "analytics_widgets"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "metric_key" varchar not null,
  "title" varchar not null,
  "range_key" varchar not null,
  "chart_type" varchar not null,
  "position" integer not null,
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  "measure_key" varchar not null default 'change',
  "group_key" varchar not null default 'unit',
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE INDEX "analytics_widgets_user_order_index" on "analytics_widgets"(
  "user_id",
  "position",
  "id"
);
CREATE INDEX "analytics_widgets_user_metric_index" on "analytics_widgets"(
  "user_id",
  "metric_key"
);
CREATE TABLE IF NOT EXISTS "import_runs"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "utility_meter_id" integer not null,
  "idempotency_key" varchar not null,
  "file_sha256" varchar not null,
  "created_count" integer not null,
  "skipped_count" integer not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("utility_meter_id") references "utility_meters"("id") on delete cascade
);
CREATE UNIQUE INDEX "import_runs_user_idempotency_unique" on "import_runs"(
  "user_id",
  "idempotency_key"
);
CREATE INDEX "import_runs_meter_created_index" on "import_runs"(
  "utility_meter_id",
  "created_at"
);
CREATE TABLE IF NOT EXISTS "mcp_action_previews"(
  "id" varchar not null,
  "user_id" integer not null,
  "mcp_access_token_id" integer not null,
  "action" varchar not null,
  "payload" text not null,
  "state" varchar not null default 'pending',
  "expires_at" datetime not null,
  "idempotency_key" varchar,
  "result" text,
  "approved_at" datetime,
  "completed_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("mcp_access_token_id") references "mcp_access_tokens"("id") on delete cascade,
  primary key("id")
);
CREATE UNIQUE INDEX "mcp_action_token_idempotency_unique" on "mcp_action_previews"(
  "mcp_access_token_id",
  "idempotency_key"
);
CREATE INDEX "mcp_action_previews_user_id_state_expires_at_index" on "mcp_action_previews"(
  "user_id",
  "state",
  "expires_at"
);
CREATE TABLE IF NOT EXISTS "ai_context_entries"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer not null,
  "scope" varchar not null,
  "project_key" varchar,
  "kind" varchar not null,
  "content" text not null,
  "source" varchar,
  "enabled" tinyint(1) not null default '1',
  "expires_at" datetime,
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade
);
CREATE INDEX "ai_context_lookup_idx" on "ai_context_entries"(
  "owner_user_id",
  "scope",
  "project_key",
  "enabled"
);
CREATE TABLE IF NOT EXISTS "mcp_access_tokens"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "name" varchar not null,
  "token_hash" varchar not null,
  "scopes" text not null,
  "expires_at" datetime,
  "revoked_at" datetime,
  "last_used_at" datetime,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade on update no action
);
CREATE UNIQUE INDEX "mcp_access_tokens_token_hash_unique" on "mcp_access_tokens"(
  "token_hash"
);
CREATE INDEX "mcp_access_tokens_user_id_revoked_at_index" on "mcp_access_tokens"(
  "user_id",
  "revoked_at"
);
CREATE TABLE IF NOT EXISTS "household_tasks"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "assignee_user_id" integer,
  "is_private" tinyint(1) not null default '1',
  "title" varchar not null,
  "description" text,
  "due_at" datetime,
  "timezone" varchar not null default 'UTC',
  "priority" varchar not null default 'medium',
  "recurrence_frequency" varchar,
  "recurrence_interval" integer not null default '1',
  "is_completed" tinyint(1) not null default '0',
  "completed_at" datetime,
  "completed_by_user_id" integer,
  "occurrence_number" integer not null default '1',
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  "recurrence_anchor_date" date,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("created_by_user_id") references "users"("id") on delete set null,
  foreign key("assignee_user_id") references "users"("id") on delete set null,
  foreign key("completed_by_user_id") references "users"("id") on delete set null
);
CREATE INDEX "household_tasks_is_private_owner_user_id_is_completed_due_at_index" on "household_tasks"(
  "is_private",
  "owner_user_id",
  "is_completed",
  "due_at"
);
CREATE INDEX "household_tasks_assignee_user_id_is_completed_due_at_index" on "household_tasks"(
  "assignee_user_id",
  "is_completed",
  "due_at"
);
CREATE INDEX "household_tasks_updated_at_id_index" on "household_tasks"(
  "updated_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "household_task_completions"(
  "id" integer primary key autoincrement not null,
  "task_id" integer not null,
  "occurrence_number" integer not null,
  "completed_by_user_id" integer,
  "completed_at" datetime not null,
  foreign key("task_id") references "household_tasks"("id") on delete cascade,
  foreign key("completed_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "household_task_completions_task_id_occurrence_number_unique" on "household_task_completions"(
  "task_id",
  "occurrence_number"
);
CREATE INDEX "household_task_completions_task_id_completed_at_id_index" on "household_task_completions"(
  "task_id",
  "completed_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "household_reminders"(
  "id" integer primary key autoincrement not null,
  "recipient_user_id" integer not null,
  "source_module" varchar not null,
  "source_type" varchar not null,
  "source_id" integer not null,
  "occurrence_key" varchar not null,
  "due_on" date not null,
  "read_at" datetime,
  "dismissed_at" datetime,
  "email_claimed_at" datetime,
  "emailed_at" datetime,
  "email_requested" tinyint(1) not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("recipient_user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "household_reminders_occurrence_unique" on "household_reminders"(
  "recipient_user_id",
  "source_module",
  "source_type",
  "source_id",
  "occurrence_key"
);
CREATE INDEX "household_reminders_inbox_index" on "household_reminders"(
  "recipient_user_id",
  "dismissed_at",
  "due_on"
);
CREATE INDEX "household_reminders_source_index" on "household_reminders"(
  "source_module",
  "source_type",
  "source_id"
);
CREATE INDEX "vehicle_maintenance_records_next_due_on_index" on "vehicle_maintenance_records"(
  "next_due_on"
);
CREATE TABLE IF NOT EXISTS "finance_import_runs"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "idempotency_key" varchar not null,
  "fingerprint" varchar not null,
  "created_count" integer not null,
  "skipped_count" integer not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "finance_import_user_idempotency_unique" on "finance_import_runs"(
  "user_id",
  "idempotency_key"
);
CREATE TABLE IF NOT EXISTS "finance_imported_transactions"(
  "id" integer primary key autoincrement not null,
  "user_id" integer not null,
  "financial_transaction_id" integer not null,
  "source_fingerprint" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("user_id") references "users"("id") on delete cascade,
  foreign key("financial_transaction_id") references "financial_transactions"("id") on delete cascade
);
CREATE UNIQUE INDEX "finance_imported_user_fingerprint_unique" on "finance_imported_transactions"(
  "user_id",
  "source_fingerprint"
);
CREATE UNIQUE INDEX "finance_imported_transactions_financial_transaction_id_unique" on "finance_imported_transactions"(
  "financial_transaction_id"
);
CREATE TABLE IF NOT EXISTS "utility_reading_revisions"(
  "id" integer primary key autoincrement not null,
  "utility_reading_id" integer not null,
  "changed_by_user_id" integer,
  "old_reading_date" date not null,
  "new_reading_date" date not null,
  "old_value" numeric not null,
  "new_value" numeric not null,
  "old_note" text,
  "new_note" text,
  "reason" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("changed_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("utility_reading_id") references "utility_readings"("id") on delete cascade on update no action
);
CREATE INDEX "utility_reading_revisions_changed_by_user_id_index" on "utility_reading_revisions"(
  "changed_by_user_id"
);
CREATE INDEX "utility_reading_revisions_history_index" on "utility_reading_revisions"(
  "utility_reading_id",
  "created_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "vehicle_odometer_revisions"(
  "id" integer primary key autoincrement not null,
  "vehicle_odometer_reading_id" integer not null,
  "changed_by_user_id" integer,
  "old_reading_date" date not null,
  "new_reading_date" date not null,
  "old_value" numeric not null,
  "new_value" numeric not null,
  "old_note" text,
  "new_note" text,
  "reason" text,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("changed_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("vehicle_odometer_reading_id") references "vehicle_odometer_readings"("id") on delete cascade on update no action
);
CREATE INDEX "vehicle_odometer_revisions_history_index" on "vehicle_odometer_revisions"(
  "vehicle_odometer_reading_id",
  "created_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "receipt_documents"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer not null,
  "is_private" tinyint(1) not null default '1',
  "financial_transaction_id" integer,
  "vehicle_cost_id" integer,
  "file_path" varchar not null,
  "mime_type" varchar not null,
  "merchant" varchar,
  "description" varchar,
  "invoice_number" varchar,
  "invoice_date" date not null,
  "amount" numeric not null,
  "currency" varchar not null,
  "tax_amount" numeric,
  "fuel_liters" numeric,
  "fuel_unit_price" numeric,
  "fuel_odometer_value" numeric,
  "idempotency_key" varchar not null,
  "file_digest" varchar not null,
  "request_fingerprint" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  "fuel_full_tank" tinyint(1) not null default '0',
  "charging_kwh" numeric,
  "charging_unit_price" numeric,
  "charging_odometer_value" numeric,
  "charging_charger_type" varchar,
  "charging_start_soc" integer,
  "charging_end_soc" integer,
  "charging_full_charge" tinyint(1) not null default '0',
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("financial_transaction_id") references "financial_transactions"("id") on delete set null,
  foreign key("vehicle_cost_id") references "vehicle_costs"("id") on delete set null
);
CREATE UNIQUE INDEX "receipt_documents_owner_idempotency_unique" on "receipt_documents"(
  "owner_user_id",
  "idempotency_key"
);
CREATE INDEX "receipt_documents_owner_created_index" on "receipt_documents"(
  "owner_user_id",
  "created_at"
);
CREATE UNIQUE INDEX "receipt_documents_file_path_unique" on "receipt_documents"(
  "file_path"
);
CREATE TABLE IF NOT EXISTS "note_folders"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer not null,
  "name" varchar not null,
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "note_folders_owner_user_id_name_unique" on "note_folders"(
  "owner_user_id",
  "name"
);
CREATE TABLE IF NOT EXISTS "notes"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer not null,
  "folder_id" integer,
  "title" varchar not null,
  "body" text not null,
  "shared_with_household" tinyint(1) not null default '0',
  "archived_at" datetime,
  "version" integer not null default '1',
  "created_at" datetime,
  "updated_at" datetime,
  "deleted_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade,
  foreign key("folder_id") references "note_folders"("id") on delete set null
);
CREATE INDEX "notes_owner_user_id_archived_at_updated_at_index" on "notes"(
  "owner_user_id",
  "archived_at",
  "updated_at"
);
CREATE INDEX "notes_shared_with_household_archived_at_updated_at_index" on "notes"(
  "shared_with_household",
  "archived_at",
  "updated_at"
);
CREATE TABLE IF NOT EXISTS "note_tags"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer not null,
  "name" varchar not null,
  "normalized_name" varchar not null,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("owner_user_id") references "users"("id") on delete cascade
);
CREATE UNIQUE INDEX "note_tags_owner_user_id_normalized_name_unique" on "note_tags"(
  "owner_user_id",
  "normalized_name"
);
CREATE TABLE IF NOT EXISTS "note_note_tag"(
  "note_id" integer not null,
  "note_tag_id" integer not null,
  foreign key("note_id") references "notes"("id") on delete cascade,
  foreign key("note_tag_id") references "note_tags"("id") on delete cascade,
  primary key("note_id", "note_tag_id")
);
CREATE INDEX "note_note_tag_note_tag_id_index" on "note_note_tag"(
  "note_tag_id"
);
CREATE TABLE IF NOT EXISTS "household_task_checklist_items"(
  "id" integer primary key autoincrement not null,
  "task_id" integer not null,
  "title" varchar not null,
  "position" integer not null default '0',
  "due_offset_days" integer,
  "due_time" time,
  "reminder_lead_minutes" integer not null default '0',
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("task_id") references "household_tasks"("id") on delete cascade
);
CREATE INDEX "household_task_checklist_items_task_id_position_id_index" on "household_task_checklist_items"(
  "task_id",
  "position",
  "id"
);
CREATE TABLE IF NOT EXISTS "household_task_checklist_occurrences"(
  "id" integer primary key autoincrement not null,
  "task_id" integer not null,
  "checklist_item_id" integer,
  "task_occurrence_number" integer not null,
  "title_snapshot" varchar not null,
  "due_at" datetime,
  "completed_at" datetime,
  "completed_by_user_id" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("task_id") references "household_tasks"("id") on delete cascade,
  foreign key("checklist_item_id") references "household_task_checklist_items"("id") on delete set null,
  foreign key("completed_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "task_checklist_item_occurrence_unique" on "household_task_checklist_occurrences"(
  "checklist_item_id",
  "task_occurrence_number"
);
CREATE INDEX "task_checklist_occurrence_state_index" on "household_task_checklist_occurrences"(
  "task_id",
  "task_occurrence_number",
  "completed_at"
);
CREATE INDEX "task_checklist_occurrence_due_index" on "household_task_checklist_occurrences"(
  "due_at",
  "completed_at"
);
CREATE UNIQUE INDEX "meal_plan_slots_source_reference_unique" on "meal_plan_slots"(
  "owner_user_id",
  "source_system",
  "source_id"
);
CREATE TABLE IF NOT EXISTS "pantry_stock_movements"(
  "id" integer primary key autoincrement not null,
  "pantry_item_id" integer not null,
  "actor_user_id" integer,
  "movement_type" varchar not null,
  "quantity_before" numeric not null,
  "quantity_delta" numeric not null,
  "quantity_after" numeric not null,
  "unit" varchar not null,
  "note" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("pantry_item_id") references "pantry_items"("id") on delete cascade,
  foreign key("actor_user_id") references "users"("id") on delete set null
);
CREATE INDEX "pantry_stock_movements_pantry_item_id_created_at_id_index" on "pantry_stock_movements"(
  "pantry_item_id",
  "created_at",
  "id"
);
CREATE TABLE IF NOT EXISTS "recipes"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default('1'),
  "title" varchar not null,
  "category" varchar,
  "instructions" text not null,
  "servings" integer,
  "preparation_minutes" integer,
  "photo_path" varchar,
  "created_at" datetime,
  "updated_at" datetime,
  "source_system" varchar,
  "source_id" varchar,
  "needs_review" tinyint(1) not null default '0',
  foreign key("created_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("owner_user_id") references "users"("id") on delete cascade on update no action
);
CREATE INDEX "recipes_category_title_index" on "recipes"("category", "title");
CREATE INDEX "recipes_is_private_owner_user_id_index" on "recipes"(
  "is_private",
  "owner_user_id"
);
CREATE UNIQUE INDEX "recipes_source_reference_unique" on "recipes"(
  "owner_user_id",
  "source_system",
  "source_id"
);
CREATE UNIQUE INDEX "tracker_entries_attachment_path_unique" on "tracker_entries"(
  "attachment_path"
);
CREATE TABLE IF NOT EXISTS "ingredients"(
  "id" integer primary key autoincrement not null,
  "name" varchar not null,
  "normalized_name" varchar not null,
  "category" varchar,
  "created_by_user_id" integer,
  "created_at" datetime,
  "updated_at" datetime,
  foreign key("created_by_user_id") references "users"("id") on delete set null
);
CREATE UNIQUE INDEX "ingredients_normalized_name_unique" on "ingredients"(
  "normalized_name"
);
CREATE TABLE IF NOT EXISTS "shopping_items"(
  "id" integer primary key autoincrement not null,
  "shopping_list_id" integer not null,
  "created_by_user_id" integer,
  "checked_by_user_id" integer,
  "name" varchar not null,
  "quantity" numeric,
  "unit" varchar,
  "sort_order" integer not null default('0'),
  "is_checked" tinyint(1) not null default('0'),
  "checked_at" datetime,
  "version" integer not null default('1'),
  "created_at" datetime,
  "updated_at" datetime,
  "pantry_received_at" datetime,
  "ingredient_id" integer,
  foreign key("checked_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("created_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("shopping_list_id") references "shopping_lists"("id") on delete cascade on update no action,
  foreign key("ingredient_id") references "ingredients"("id") on delete set null
);
CREATE INDEX "shopping_items_shopping_list_id_is_checked_sort_order_id_index" on "shopping_items"(
  "shopping_list_id",
  "is_checked",
  "sort_order",
  "id"
);
CREATE TABLE IF NOT EXISTS "pantry_items"(
  "id" integer primary key autoincrement not null,
  "owner_user_id" integer,
  "created_by_user_id" integer,
  "is_private" tinyint(1) not null default('1'),
  "name" varchar not null,
  "quantity" numeric not null default('0.000'),
  "unit" varchar not null,
  "location" varchar,
  "best_before_on" date,
  "version" integer not null default('1'),
  "created_at" datetime,
  "updated_at" datetime,
  "ingredient_id" integer,
  foreign key("created_by_user_id") references "users"("id") on delete set null on update no action,
  foreign key("owner_user_id") references "users"("id") on delete cascade on update no action,
  foreign key("ingredient_id") references "ingredients"("id") on delete set null
);
CREATE INDEX "pantry_items_best_before_on_id_index" on "pantry_items"(
  "best_before_on",
  "id"
);
CREATE INDEX "pantry_items_is_private_owner_user_id_index" on "pantry_items"(
  "is_private",
  "owner_user_id"
);
CREATE TABLE IF NOT EXISTS "recipe_ingredients"(
  "id" integer primary key autoincrement not null,
  "recipe_id" integer not null,
  "position" integer not null,
  "name" varchar not null,
  "quantity" numeric,
  "unit" varchar,
  "note" varchar,
  "ingredient_id" integer,
  foreign key("ingredient_id") references "ingredients"("id") on delete set null on update no action,
  foreign key("recipe_id") references "recipes"("id") on delete cascade on update no action
);
CREATE UNIQUE INDEX "recipe_ingredients_recipe_id_position_unique" on "recipe_ingredients"(
  "recipe_id",
  "position"
);

INSERT INTO migrations VALUES(1,'0001_01_01_000000_create_users_table',1);
INSERT INTO migrations VALUES(2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO migrations VALUES(3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO migrations VALUES(4,'0001_01_01_000003_create_household_settings_table',1);
INSERT INTO migrations VALUES(5,'0001_01_01_000004_add_normalized_email_unique_index',1);
INSERT INTO migrations VALUES(6,'2026_10_19_000001_create_invitations_table',1);
INSERT INTO migrations VALUES(7,'2026_10_19_000002_create_household_audit_events_table',1);
INSERT INTO migrations VALUES(8,'2026_10_19_000003_create_module_states_table',1);
INSERT INTO migrations VALUES(9,'2026_10_19_000004_create_module_permission_tables',1);
INSERT INTO migrations VALUES(10,'2026_10_19_000005_create_tracking_tables',1);
INSERT INTO migrations VALUES(11,'2026_10_20_000001_create_utility_meter_tables',1);
INSERT INTO migrations VALUES(12,'2026_10_20_000002_create_vehicle_tables',1);
INSERT INTO migrations VALUES(13,'2026_10_20_000003_create_finance_tables',1);
INSERT INTO migrations VALUES(14,'2026_10_20_000004_create_recipe_tables',1);
INSERT INTO migrations VALUES(15,'2026_10_20_000005_create_meal_plan_slots_table',1);
INSERT INTO migrations VALUES(16,'2026_10_20_000006_create_pantry_tables',1);
INSERT INTO migrations VALUES(17,'2026_10_20_000007_create_shopping_tables',1);
INSERT INTO migrations VALUES(18,'2026_10_20_000008_create_analytics_widgets_table',1);
INSERT INTO migrations VALUES(19,'2026_10_20_000009_create_import_runs_table',1);
INSERT INTO migrations VALUES(20,'2026_10_20_000010_create_mcp_access_tables',1);
INSERT INTO migrations VALUES(21,'2026_10_20_000011_add_ai_context_enabled_to_users_table',1);
INSERT INTO migrations VALUES(22,'2026_10_20_000012_create_ai_context_entries_table',1);
INSERT INTO migrations VALUES(23,'2026_10_21_000001_allow_non_expiring_mcp_tokens',1);
INSERT INTO migrations VALUES(24,'2026_10_22_000001_add_ai_provider_settings_to_household_settings',1);
INSERT INTO migrations VALUES(25,'2026_10_22_000002_remove_ai_module_permissions',1);
INSERT INTO migrations VALUES(26,'2026_10_22_000003_add_user_locale_preferences',1);
INSERT INTO migrations VALUES(27,'2026_10_23_000001_create_household_tasks_tables',1);
INSERT INTO migrations VALUES(28,'2026_10_24_000001_add_recurrence_anchor_date_to_household_tasks',1);
INSERT INTO migrations VALUES(29,'2026_10_24_000001_add_reminder_preferences_and_records',1);
INSERT INTO migrations VALUES(30,'2026_10_24_000001_create_finance_import_runs_table',1);
INSERT INTO migrations VALUES(31,'2026_10_24_000002_create_finance_imported_transactions_table',1);
INSERT INTO migrations VALUES(32,'2026_10_24_000003_add_payee_to_financial_transactions_table',1);
INSERT INTO migrations VALUES(33,'2026_10_24_000003_make_correction_reasons_optional',1);
INSERT INTO migrations VALUES(34,'2026_10_26_000001_add_ip_allowlist_to_household_settings',1);
INSERT INTO migrations VALUES(35,'2026_10_29_000001_create_receipt_documents_table',1);
INSERT INTO migrations VALUES(36,'2026_10_29_000002_add_fuel_details_to_vehicle_costs',1);
INSERT INTO migrations VALUES(37,'2026_10_29_160000_create_notes_module_tables',1);
INSERT INTO migrations VALUES(38,'2026_10_29_161000_create_household_task_checklist_tables',1);
INSERT INTO migrations VALUES(39,'2026_11_02_000001_remove_pantry_module',1);
INSERT INTO migrations VALUES(40,'2026_11_06_000001_add_source_references_to_food_records',1);
INSERT INTO migrations VALUES(41,'2026_11_06_000001_restore_pantry_module_tables',1);
INSERT INTO migrations VALUES(42,'2026_11_08_000001_add_full_tank_markers_to_fuel_records',1);
INSERT INTO migrations VALUES(43,'2026_11_08_000001_allow_incomplete_recipe_imports',1);
INSERT INTO migrations VALUES(44,'2026_11_10_000001_add_tracker_entry_attachments',1);
INSERT INTO migrations VALUES(45,'2026_11_10_000001_add_vehicle_cost_invoices',1);
INSERT INTO migrations VALUES(46,'2026_11_23_000001_add_recipe_units_to_users_table',1);
INSERT INTO migrations VALUES(47,'2026_11_23_000002_add_pantry_received_marker_to_shopping_items',1);
INSERT INTO migrations VALUES(48,'2026_11_23_000003_add_analytics_chart_columns',1);
INSERT INTO migrations VALUES(49,'2026_11_23_000004_remove_finance_and_import_module_access',1);
INSERT INTO migrations VALUES(50,'2026_11_30_000001_create_ingredient_catalog',1);
INSERT INTO migrations VALUES(51,'2026_12_08_000001_add_electric_charging_to_vehicle_costs',1);
