--
-- PostgreSQL database dump
--

\restrict A8VVGt0ZqdpxPf8PiXQ04ZsfxZjpIVgLD6wwGSw2iqjV5q4JMEeiSnD8O94HAXf

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12 (Debian 17.12-1.pgdg12+1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: ai_context_entries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ai_context_entries (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    scope character varying(16) NOT NULL,
    project_key character varying(120),
    kind character varying(40) NOT NULL,
    content text NOT NULL,
    source character varying(120),
    enabled boolean DEFAULT true NOT NULL,
    expires_at timestamp(0) with time zone,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: ai_context_entries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ai_context_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ai_context_entries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ai_context_entries_id_seq OWNED BY public.ai_context_entries.id;


--
-- Name: analytics_widgets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.analytics_widgets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    metric_key character varying(64) NOT NULL,
    title character varying(80) NOT NULL,
    range_key character varying(8) NOT NULL,
    chart_type character varying(8) NOT NULL,
    "position" smallint NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    measure_key character varying(24) DEFAULT 'change'::character varying NOT NULL,
    group_key character varying(24) DEFAULT 'unit'::character varying NOT NULL,
    CONSTRAINT analytics_widgets_chart_type_check CHECK (((chart_type)::text = ANY (ARRAY[('line'::character varying)::text, ('bar'::character varying)::text]))),
    CONSTRAINT analytics_widgets_metric_key_check CHECK (((metric_key)::text = ANY (ARRAY[('finance.expenses'::character varying)::text, ('utilities.consumption'::character varying)::text, ('vehicles.distance'::character varying)::text]))),
    CONSTRAINT analytics_widgets_range_key_check CHECK (((range_key)::text = ANY (ARRAY[('30d'::character varying)::text, ('90d'::character varying)::text, ('12m'::character varying)::text]))),
    CONSTRAINT analytics_widgets_version_check CHECK ((version > 0))
);


--
-- Name: analytics_widgets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.analytics_widgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: analytics_widgets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.analytics_widgets_id_seq OWNED BY public.analytics_widgets.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: finance_budgets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_budgets (
    id bigint NOT NULL,
    finance_category_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character(3) NOT NULL,
    period_start date NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT finance_budgets_amount_check CHECK ((amount > (0)::numeric)),
    CONSTRAINT finance_budgets_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text)),
    CONSTRAINT finance_budgets_month_start_check CHECK ((EXTRACT(day FROM period_start) = (1)::numeric)),
    CONSTRAINT finance_budgets_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL))))
);


--
-- Name: finance_budgets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.finance_budgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: finance_budgets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.finance_budgets_id_seq OWNED BY public.finance_budgets.id;


--
-- Name: finance_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_categories (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    type character varying(12) NOT NULL,
    name character varying(80) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT finance_categories_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT finance_categories_type_check CHECK (((type)::text = ANY (ARRAY[('income'::character varying)::text, ('expense'::character varying)::text])))
);


--
-- Name: finance_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.finance_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: finance_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.finance_categories_id_seq OWNED BY public.finance_categories.id;


--
-- Name: finance_import_runs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_import_runs (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    idempotency_key uuid NOT NULL,
    fingerprint character(64) NOT NULL,
    created_count smallint NOT NULL,
    skipped_count smallint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: finance_import_runs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.finance_import_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: finance_import_runs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.finance_import_runs_id_seq OWNED BY public.finance_import_runs.id;


--
-- Name: finance_imported_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_imported_transactions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    financial_transaction_id bigint NOT NULL,
    source_fingerprint character(64) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: finance_imported_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.finance_imported_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: finance_imported_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.finance_imported_transactions_id_seq OWNED BY public.finance_imported_transactions.id;


--
-- Name: finance_recurring_entries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.finance_recurring_entries (
    id bigint NOT NULL,
    finance_category_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    type character varying(12) NOT NULL,
    description character varying(200) NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character(3) NOT NULL,
    frequency character varying(12) NOT NULL,
    starts_on date NOT NULL,
    next_due_on date,
    ends_on date,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT finance_recurring_amount_check CHECK ((amount > (0)::numeric)),
    CONSTRAINT finance_recurring_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text)),
    CONSTRAINT finance_recurring_dates_check CHECK ((((ends_on IS NULL) OR (ends_on >= starts_on)) AND ((next_due_on IS NULL) OR (next_due_on >= starts_on)))),
    CONSTRAINT finance_recurring_frequency_check CHECK (((frequency)::text = ANY (ARRAY[('weekly'::character varying)::text, ('monthly'::character varying)::text, ('quarterly'::character varying)::text, ('yearly'::character varying)::text]))),
    CONSTRAINT finance_recurring_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT finance_recurring_type_check CHECK (((type)::text = ANY (ARRAY[('income'::character varying)::text, ('expense'::character varying)::text])))
);


--
-- Name: finance_recurring_entries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.finance_recurring_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: finance_recurring_entries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.finance_recurring_entries_id_seq OWNED BY public.finance_recurring_entries.id;


--
-- Name: financial_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.financial_transactions (
    id bigint NOT NULL,
    finance_category_id bigint NOT NULL,
    finance_recurring_entry_id bigint,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    type character varying(12) NOT NULL,
    description character varying(200) NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character(3) NOT NULL,
    occurred_on date NOT NULL,
    recurring_occurrence_on date,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    payee character varying(200),
    CONSTRAINT financial_transactions_amount_check CHECK ((amount > (0)::numeric)),
    CONSTRAINT financial_transactions_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text)),
    CONSTRAINT financial_transactions_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT financial_transactions_type_check CHECK (((type)::text = ANY (ARRAY[('income'::character varying)::text, ('expense'::character varying)::text])))
);


--
-- Name: financial_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.financial_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: financial_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.financial_transactions_id_seq OWNED BY public.financial_transactions.id;


--
-- Name: household_audit_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_audit_events (
    id bigint NOT NULL,
    actor_user_id bigint,
    subject_user_id bigint NOT NULL,
    action character varying(64) NOT NULL,
    details json,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: household_audit_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_audit_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_audit_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_audit_events_id_seq OWNED BY public.household_audit_events.id;


--
-- Name: household_reminders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_reminders (
    id bigint NOT NULL,
    recipient_user_id bigint NOT NULL,
    source_module character varying(32) NOT NULL,
    source_type character varying(48) NOT NULL,
    source_id bigint NOT NULL,
    occurrence_key character varying(80) NOT NULL,
    due_on date NOT NULL,
    read_at timestamp(0) with time zone,
    dismissed_at timestamp(0) with time zone,
    email_claimed_at timestamp(0) with time zone,
    emailed_at timestamp(0) with time zone,
    email_requested boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: household_reminders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_reminders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_reminders_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_reminders_id_seq OWNED BY public.household_reminders.id;


--
-- Name: household_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_settings (
    id smallint DEFAULT '1'::smallint NOT NULL,
    setup_completed_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    ai_provider character varying(32),
    ai_base_url character varying(2048),
    ai_model character varying(120),
    ai_api_key text,
    ai_external_provider boolean,
    ip_allowlist json,
    CONSTRAINT household_settings_singleton_id_check CHECK ((id = 1))
);


--
-- Name: household_task_checklist_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_task_checklist_items (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    title character varying(180) NOT NULL,
    "position" smallint DEFAULT '0'::smallint NOT NULL,
    due_offset_days integer,
    due_time time(0) without time zone,
    reminder_lead_minutes integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT task_checklist_due_pair_check CHECK ((((due_offset_days IS NULL) AND (due_time IS NULL)) OR (due_time IS NOT NULL))),
    CONSTRAINT task_checklist_lead_check CHECK ((reminder_lead_minutes <= 43200))
);


--
-- Name: household_task_checklist_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_task_checklist_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_task_checklist_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_task_checklist_items_id_seq OWNED BY public.household_task_checklist_items.id;


--
-- Name: household_task_checklist_occurrences; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_task_checklist_occurrences (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    checklist_item_id bigint,
    task_occurrence_number integer NOT NULL,
    title_snapshot character varying(180) NOT NULL,
    due_at timestamp(0) with time zone,
    completed_at timestamp(0) with time zone,
    completed_by_user_id bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT task_checklist_completion_state_check CHECK ((((completed_at IS NULL) AND (completed_by_user_id IS NULL)) OR (completed_at IS NOT NULL))),
    CONSTRAINT task_checklist_occurrence_number_check CHECK ((task_occurrence_number >= 1))
);


--
-- Name: household_task_checklist_occurrences_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_task_checklist_occurrences_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_task_checklist_occurrences_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_task_checklist_occurrences_id_seq OWNED BY public.household_task_checklist_occurrences.id;


--
-- Name: household_task_completions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_task_completions (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    occurrence_number integer NOT NULL,
    completed_by_user_id bigint,
    completed_at timestamp(0) with time zone NOT NULL
);


--
-- Name: household_task_completions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_task_completions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_task_completions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_task_completions_id_seq OWNED BY public.household_task_completions.id;


--
-- Name: household_tasks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.household_tasks (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    assignee_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    title character varying(180) NOT NULL,
    description text,
    due_at timestamp(0) with time zone,
    timezone character varying(64) DEFAULT 'UTC'::character varying NOT NULL,
    priority character varying(8) DEFAULT 'medium'::character varying NOT NULL,
    recurrence_frequency character varying(8),
    recurrence_interval smallint DEFAULT '1'::smallint NOT NULL,
    is_completed boolean DEFAULT false NOT NULL,
    completed_at timestamp(0) with time zone,
    completed_by_user_id bigint,
    occurrence_number integer DEFAULT 1 NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    recurrence_anchor_date date,
    CONSTRAINT household_tasks_completed_state_check CHECK (((is_completed AND (recurrence_frequency IS NULL) AND (completed_at IS NOT NULL)) OR ((NOT is_completed) AND (completed_at IS NULL)))),
    CONSTRAINT household_tasks_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT household_tasks_priority_check CHECK (((priority)::text = ANY (ARRAY[('low'::character varying)::text, ('medium'::character varying)::text, ('high'::character varying)::text]))),
    CONSTRAINT household_tasks_recurrence_check CHECK ((((recurrence_frequency IS NULL) AND (recurrence_interval = 1) AND (recurrence_anchor_date IS NULL)) OR (((recurrence_frequency)::text = ANY (ARRAY[('daily'::character varying)::text, ('weekly'::character varying)::text, ('monthly'::character varying)::text, ('yearly'::character varying)::text])) AND (due_at IS NOT NULL) AND ((recurrence_interval >= 1) AND (recurrence_interval <= 99)) AND (recurrence_anchor_date IS NOT NULL)))),
    CONSTRAINT household_tasks_version_check CHECK (((version >= 1) AND (occurrence_number >= 1)))
);


--
-- Name: household_tasks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.household_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: household_tasks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.household_tasks_id_seq OWNED BY public.household_tasks.id;


--
-- Name: import_runs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.import_runs (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    utility_meter_id bigint NOT NULL,
    idempotency_key uuid NOT NULL,
    file_sha256 character(64) NOT NULL,
    created_count smallint NOT NULL,
    skipped_count smallint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: import_runs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.import_runs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: import_runs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.import_runs_id_seq OWNED BY public.import_runs.id;


--
-- Name: ingredients; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ingredients (
    id bigint NOT NULL,
    name character varying(180) NOT NULL,
    normalized_name character varying(180) NOT NULL,
    category character varying(80),
    created_by_user_id bigint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: ingredients_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.ingredients_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: ingredients_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.ingredients_id_seq OWNED BY public.ingredients.id;


--
-- Name: invitations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invitations (
    id bigint NOT NULL,
    email character varying(255) NOT NULL,
    token_hash character(64) NOT NULL,
    invited_by bigint,
    expires_at timestamp(0) with time zone NOT NULL,
    accepted_at timestamp(0) with time zone,
    revoked_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: invitations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invitations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invitations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invitations_id_seq OWNED BY public.invitations.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: mcp_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.mcp_access_tokens (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    name character varying(100) NOT NULL,
    token_hash character(64) NOT NULL,
    scopes json NOT NULL,
    expires_at timestamp(0) with time zone,
    revoked_at timestamp(0) with time zone,
    last_used_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: mcp_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.mcp_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: mcp_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.mcp_access_tokens_id_seq OWNED BY public.mcp_access_tokens.id;


--
-- Name: mcp_action_previews; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.mcp_action_previews (
    id uuid NOT NULL,
    user_id bigint NOT NULL,
    mcp_access_token_id bigint NOT NULL,
    action character varying(64) NOT NULL,
    payload text NOT NULL,
    state character varying(16) DEFAULT 'pending'::character varying NOT NULL,
    expires_at timestamp(0) with time zone NOT NULL,
    idempotency_key uuid,
    result json,
    approved_at timestamp(0) with time zone,
    completed_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: meal_plan_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.meal_plan_slots (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    recipe_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    scope_key character varying(40) NOT NULL,
    planned_for date NOT NULL,
    meal_type character varying(12) NOT NULL,
    dish_type character varying(12) NOT NULL,
    dish_name character varying(180),
    servings smallint DEFAULT '2'::smallint NOT NULL,
    notes text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    source_system character varying(40),
    source_id character varying(180),
    CONSTRAINT meal_plan_slots_dish_type_check CHECK (((((dish_type)::text = 'free_text'::text) AND (dish_name IS NOT NULL) AND (recipe_id IS NULL)) OR (((dish_type)::text = 'recipe'::text) AND (dish_name IS NULL)))),
    CONSTRAINT meal_plan_slots_meal_type_check CHECK (((meal_type)::text = ANY (ARRAY[('breakfast'::character varying)::text, ('lunch'::character varying)::text, ('dinner'::character varying)::text]))),
    CONSTRAINT meal_plan_slots_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT meal_plan_slots_servings_check CHECK (((servings >= 1) AND (servings <= 1000)))
);


--
-- Name: meal_plan_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.meal_plan_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: meal_plan_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.meal_plan_slots_id_seq OWNED BY public.meal_plan_slots.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: module_states; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.module_states (
    module_key character varying(64) NOT NULL,
    is_enabled boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: module_user_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.module_user_permissions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    module_key character varying(64) NOT NULL,
    can_view boolean DEFAULT false NOT NULL,
    can_create boolean DEFAULT false NOT NULL,
    can_edit boolean DEFAULT false NOT NULL,
    can_manage boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: module_user_permissions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.module_user_permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: module_user_permissions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.module_user_permissions_id_seq OWNED BY public.module_user_permissions.id;


--
-- Name: note_folders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.note_folders (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    name character varying(80) NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: note_folders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.note_folders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: note_folders_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.note_folders_id_seq OWNED BY public.note_folders.id;


--
-- Name: note_note_tag; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.note_note_tag (
    note_id bigint NOT NULL,
    note_tag_id bigint NOT NULL
);


--
-- Name: note_tags; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.note_tags (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    name character varying(48) NOT NULL,
    normalized_name character varying(48) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: note_tags_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.note_tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: note_tags_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.note_tags_id_seq OWNED BY public.note_tags.id;


--
-- Name: notes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notes (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    folder_id bigint,
    title character varying(180) NOT NULL,
    body text NOT NULL,
    shared_with_household boolean DEFAULT false NOT NULL,
    archived_at timestamp(0) with time zone,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    deleted_at timestamp(0) with time zone
);


--
-- Name: notes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.notes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: notes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.notes_id_seq OWNED BY public.notes.id;


--
-- Name: pantry_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pantry_items (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    name character varying(180) NOT NULL,
    quantity numeric(14,3) DEFAULT 0.000 NOT NULL,
    unit character varying(32) NOT NULL,
    location character varying(120),
    best_before_on date,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    ingredient_id bigint,
    CONSTRAINT pantry_items_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT pantry_items_quantity_check CHECK ((quantity >= (0)::numeric)),
    CONSTRAINT pantry_items_version_check CHECK ((version >= 1))
);


--
-- Name: pantry_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pantry_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pantry_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pantry_items_id_seq OWNED BY public.pantry_items.id;


--
-- Name: pantry_stock_movements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pantry_stock_movements (
    id bigint NOT NULL,
    pantry_item_id bigint NOT NULL,
    actor_user_id bigint,
    movement_type character varying(12) NOT NULL,
    quantity_before numeric(14,3) NOT NULL,
    quantity_delta numeric(14,3) NOT NULL,
    quantity_after numeric(14,3) NOT NULL,
    unit character varying(32) NOT NULL,
    note character varying(500),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT pantry_stock_movements_initial_check CHECK ((((movement_type)::text <> 'initial'::text) OR ((quantity_before = (0)::numeric) AND (quantity_delta > (0)::numeric)))),
    CONSTRAINT pantry_stock_movements_quantity_check CHECK (((quantity_before >= (0)::numeric) AND (quantity_after >= (0)::numeric) AND (quantity_delta <> (0)::numeric) AND ((quantity_before + quantity_delta) = quantity_after))),
    CONSTRAINT pantry_stock_movements_type_check CHECK (((movement_type)::text = ANY (ARRAY[('initial'::character varying)::text, ('adjustment'::character varying)::text])))
);


--
-- Name: pantry_stock_movements_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pantry_stock_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pantry_stock_movements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pantry_stock_movements_id_seq OWNED BY public.pantry_stock_movements.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: receipt_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.receipt_documents (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    is_private boolean DEFAULT true NOT NULL,
    financial_transaction_id bigint,
    vehicle_cost_id bigint,
    file_path character varying(255) NOT NULL,
    mime_type character varying(32) NOT NULL,
    merchant character varying(200),
    description character varying(200),
    invoice_number character varying(100),
    invoice_date date NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character(3) NOT NULL,
    tax_amount numeric(18,2),
    fuel_liters numeric(14,3),
    fuel_unit_price numeric(14,4),
    fuel_odometer_value numeric(20,3),
    idempotency_key uuid NOT NULL,
    file_digest character(64) NOT NULL,
    request_fingerprint character(64) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    fuel_full_tank boolean DEFAULT false NOT NULL,
    charging_kwh numeric(14,3),
    charging_unit_price numeric(14,4),
    charging_odometer_value numeric(20,3),
    charging_charger_type character varying(8),
    charging_start_soc smallint,
    charging_end_soc smallint,
    charging_full_charge boolean DEFAULT false NOT NULL,
    CONSTRAINT receipt_documents_amount_check CHECK (((amount >= (0)::numeric) AND ((tax_amount IS NULL) OR (tax_amount >= (0)::numeric)))),
    CONSTRAINT receipt_documents_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text)),
    CONSTRAINT receipt_documents_fuel_full_tank_check CHECK (((NOT fuel_full_tank) OR ((fuel_liters IS NOT NULL) AND (fuel_odometer_value IS NOT NULL)))),
    CONSTRAINT receipt_documents_fuel_pair_check CHECK (((fuel_liters IS NULL) = (fuel_unit_price IS NULL))),
    CONSTRAINT receipt_documents_fuel_values_check CHECK ((((fuel_liters IS NULL) OR (fuel_liters > (0)::numeric)) AND ((fuel_unit_price IS NULL) OR (fuel_unit_price > (0)::numeric)) AND ((fuel_odometer_value IS NULL) OR (fuel_odometer_value >= (0)::numeric)))),
    CONSTRAINT receipt_documents_charging_values_check CHECK (((charging_kwh IS NULL) OR (charging_kwh > (0)::numeric)) AND ((charging_unit_price IS NULL) OR (charging_unit_price > (0)::numeric)) AND ((charging_odometer_value IS NULL) OR (charging_odometer_value >= (0)::numeric)) AND ((charging_charger_type IS NULL) OR ((charging_charger_type)::text = ANY (ARRAY['home'::text, 'ac'::text, 'dc'::text]))) AND ((charging_start_soc IS NULL) OR ((charging_start_soc >= 0) AND (charging_start_soc <= 100))) AND ((charging_end_soc IS NULL) OR ((charging_end_soc >= 0) AND (charging_end_soc <= 100)))),
    CONSTRAINT receipt_documents_mime_type_check CHECK (((mime_type)::text = ANY (ARRAY[('application/pdf'::character varying)::text, ('image/jpeg'::character varying)::text, ('image/png'::character varying)::text]))),
    CONSTRAINT receipt_documents_target_check CHECK (((financial_transaction_id IS NULL) OR (vehicle_cost_id IS NULL)))
);


--
-- Name: receipt_documents_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.receipt_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: receipt_documents_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.receipt_documents_id_seq OWNED BY public.receipt_documents.id;


--
-- Name: recipe_favorites; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recipe_favorites (
    recipe_id bigint NOT NULL,
    user_id bigint NOT NULL
);


--
-- Name: recipe_ingredients; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recipe_ingredients (
    id bigint NOT NULL,
    recipe_id bigint NOT NULL,
    "position" smallint NOT NULL,
    name character varying(180) NOT NULL,
    quantity numeric(14,4),
    unit character varying(40),
    note character varying(160),
    ingredient_id bigint,
    CONSTRAINT recipe_ingredients_quantity_check CHECK ((quantity > (0)::numeric)),
    CONSTRAINT recipe_ingredients_quantity_unit_check CHECK ((((quantity IS NULL) AND (unit IS NULL)) OR ((quantity IS NOT NULL) AND (unit IS NOT NULL))))
);


--
-- Name: recipe_ingredients_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recipe_ingredients_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recipe_ingredients_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recipe_ingredients_id_seq OWNED BY public.recipe_ingredients.id;


--
-- Name: recipes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recipes (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    title character varying(180) NOT NULL,
    category character varying(80),
    instructions text NOT NULL,
    servings smallint,
    preparation_minutes smallint,
    photo_path character varying(255),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    source_system character varying(40),
    source_id character varying(180),
    needs_review boolean DEFAULT false NOT NULL,
    CONSTRAINT recipes_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT recipes_preparation_minutes_check CHECK (((preparation_minutes IS NULL) OR ((preparation_minutes >= 1) AND (preparation_minutes <= 1440)))),
    CONSTRAINT recipes_servings_check CHECK (((servings >= 1) AND (servings <= 1000)))
);


--
-- Name: recipes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recipes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recipes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recipes_id_seq OWNED BY public.recipes.id;


--
-- Name: resource_user_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.resource_user_permissions (
    id bigint NOT NULL,
    resource_type character varying(255) NOT NULL,
    resource_id bigint NOT NULL,
    user_id bigint NOT NULL,
    capability character varying(16) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: resource_user_permissions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.resource_user_permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: resource_user_permissions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.resource_user_permissions_id_seq OWNED BY public.resource_user_permissions.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: shopping_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.shopping_items (
    id bigint NOT NULL,
    shopping_list_id bigint NOT NULL,
    created_by_user_id bigint,
    checked_by_user_id bigint,
    name character varying(180) NOT NULL,
    quantity numeric(14,3),
    unit character varying(32),
    sort_order integer DEFAULT 0 NOT NULL,
    is_checked boolean DEFAULT false NOT NULL,
    checked_at timestamp(0) with time zone,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    pantry_received_at timestamp(0) with time zone,
    ingredient_id bigint,
    CONSTRAINT shopping_items_checked_state_check CHECK (((is_checked AND (checked_at IS NOT NULL)) OR ((NOT is_checked) AND (checked_at IS NULL)))),
    CONSTRAINT shopping_items_quantity_check CHECK (((quantity IS NULL) OR (quantity > (0)::numeric))),
    CONSTRAINT shopping_items_quantity_unit_check CHECK ((((quantity IS NULL) AND (unit IS NULL)) OR ((quantity IS NOT NULL) AND (unit IS NOT NULL)))),
    CONSTRAINT shopping_items_version_check CHECK (((version >= 1) AND (sort_order >= 0)))
);


--
-- Name: shopping_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.shopping_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: shopping_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.shopping_items_id_seq OWNED BY public.shopping_items.id;


--
-- Name: shopping_list_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.shopping_list_events (
    id bigint NOT NULL,
    shopping_list_id bigint NOT NULL,
    shopping_item_id bigint,
    actor_user_id bigint,
    event_type character varying(24) NOT NULL,
    before_state json,
    after_state json,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT shopping_list_events_type_check CHECK (((event_type)::text = ANY (ARRAY[('list_created'::character varying)::text, ('list_renamed'::character varying)::text, ('item_added'::character varying)::text, ('item_updated'::character varying)::text, ('item_checked'::character varying)::text, ('item_unchecked'::character varying)::text, ('item_deleted'::character varying)::text, ('item_reordered'::character varying)::text, ('item_added_to_pantry'::character varying)::text])))
);


--
-- Name: shopping_list_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.shopping_list_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: shopping_list_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.shopping_list_events_id_seq OWNED BY public.shopping_list_events.id;


--
-- Name: shopping_lists; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.shopping_lists (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    name character varying(160) NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT shopping_lists_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT shopping_lists_version_check CHECK ((version >= 1))
);


--
-- Name: shopping_lists_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.shopping_lists_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: shopping_lists_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.shopping_lists_id_seq OWNED BY public.shopping_lists.id;


--
-- Name: tracker_definitions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tracker_definitions (
    id bigint NOT NULL,
    created_by_user_id bigint,
    owner_user_id bigint,
    name character varying(120) NOT NULL,
    description character varying(500),
    is_private boolean DEFAULT true NOT NULL,
    schema_version smallint DEFAULT '1'::smallint NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: tracker_definitions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tracker_definitions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tracker_definitions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tracker_definitions_id_seq OWNED BY public.tracker_definitions.id;


--
-- Name: tracker_entries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tracker_entries (
    id bigint NOT NULL,
    tracker_definition_id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    schema_version smallint NOT NULL,
    recorded_at timestamp(0) with time zone NOT NULL,
    note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    attachment_path character varying(255),
    attachment_name character varying(255),
    attachment_mime character varying(100),
    attachment_size bigint
);


--
-- Name: tracker_entries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tracker_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tracker_entries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tracker_entries_id_seq OWNED BY public.tracker_entries.id;


--
-- Name: tracker_entry_values; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tracker_entry_values (
    id bigint NOT NULL,
    tracker_entry_id bigint NOT NULL,
    tracker_field_id bigint NOT NULL,
    field_key_snapshot character varying(26) NOT NULL,
    field_label_snapshot character varying(120) NOT NULL,
    data_type_snapshot character varying(16) NOT NULL,
    unit_snapshot character varying(32),
    decimal_value numeric(20,6),
    text_value text,
    date_value date,
    boolean_value boolean,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: tracker_entry_values_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tracker_entry_values_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tracker_entry_values_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tracker_entry_values_id_seq OWNED BY public.tracker_entry_values.id;


--
-- Name: tracker_fields; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tracker_fields (
    id bigint NOT NULL,
    tracker_definition_id bigint NOT NULL,
    field_key character varying(26) NOT NULL,
    label character varying(120) NOT NULL,
    data_type character varying(16) NOT NULL,
    unit character varying(32),
    is_required boolean DEFAULT false NOT NULL,
    minimum numeric(20,6),
    maximum numeric(20,6),
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    created_version smallint DEFAULT '1'::smallint NOT NULL,
    retired_version smallint,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: tracker_fields_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tracker_fields_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tracker_fields_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tracker_fields_id_seq OWNED BY public.tracker_fields.id;


--
-- Name: tracker_schema_revisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tracker_schema_revisions (
    id bigint NOT NULL,
    tracker_definition_id bigint NOT NULL,
    changed_by_user_id bigint,
    version smallint NOT NULL,
    schema_snapshot json NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: tracker_schema_revisions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tracker_schema_revisions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tracker_schema_revisions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tracker_schema_revisions_id_seq OWNED BY public.tracker_schema_revisions.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_admin boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    ai_context_enabled boolean DEFAULT true NOT NULL,
    language character varying(2) DEFAULT 'en'::character varying NOT NULL,
    number_locale character varying(5) DEFAULT 'en-US'::character varying NOT NULL,
    default_currency character varying(3) DEFAULT 'EUR'::character varying NOT NULL,
    currency_display character varying(8) DEFAULT 'code'::character varying NOT NULL,
    reminder_email_enabled boolean DEFAULT false NOT NULL,
    reminder_lead_days smallint DEFAULT '3'::smallint NOT NULL,
    reminder_sources json DEFAULT '{"finance":true,"vehicles":true,"utilities":true,"pantry":true,"tasks":true}'::json NOT NULL,
    recipe_units json
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: utility_meters; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.utility_meters (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    name character varying(120) NOT NULL,
    meter_type character varying(16) NOT NULL,
    unit character varying(8) NOT NULL,
    description text,
    is_private boolean DEFAULT true NOT NULL,
    alert_threshold numeric(20,6),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT utility_meters_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT utility_meters_threshold_nonnegative_check CHECK (((alert_threshold IS NULL) OR (alert_threshold >= (0)::numeric))),
    CONSTRAINT utility_meters_type_unit_check CHECK (((((meter_type)::text = 'electricity'::text) AND ((unit)::text = 'kWh'::text)) OR (((meter_type)::text = ANY (ARRAY[('gas'::character varying)::text, ('water'::character varying)::text])) AND ((unit)::text = 'm³'::text))))
);


--
-- Name: utility_meters_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.utility_meters_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: utility_meters_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.utility_meters_id_seq OWNED BY public.utility_meters.id;


--
-- Name: utility_reading_revisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.utility_reading_revisions (
    id bigint NOT NULL,
    utility_reading_id bigint NOT NULL,
    changed_by_user_id bigint,
    old_reading_date date NOT NULL,
    new_reading_date date NOT NULL,
    old_value numeric(20,6) NOT NULL,
    new_value numeric(20,6) NOT NULL,
    old_note text,
    new_note text,
    reason text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: utility_reading_revisions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.utility_reading_revisions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: utility_reading_revisions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.utility_reading_revisions_id_seq OWNED BY public.utility_reading_revisions.id;


--
-- Name: utility_readings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.utility_readings (
    id bigint NOT NULL,
    utility_meter_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    reading_date date NOT NULL,
    value numeric(20,6) NOT NULL,
    note text,
    photo_path text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT utility_readings_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT utility_readings_value_nonnegative_check CHECK ((value >= (0)::numeric))
);


--
-- Name: utility_readings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.utility_readings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: utility_readings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.utility_readings_id_seq OWNED BY public.utility_readings.id;


--
-- Name: vehicle_costs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicle_costs (
    id bigint NOT NULL,
    vehicle_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    category character varying(24) NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character(3) NOT NULL,
    period_start date NOT NULL,
    period_end date,
    period character varying(16) DEFAULT 'once'::character varying NOT NULL,
    description character varying(500),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    fuel_liters numeric(14,3),
    fuel_unit_price numeric(14,4),
    fuel_odometer_value numeric(20,3),
    fuel_full_tank boolean DEFAULT false NOT NULL,
    charging_kwh numeric(14,3),
    charging_unit_price numeric(14,4),
    charging_odometer_value numeric(20,3),
    charging_charger_type character varying(8),
    charging_start_soc smallint,
    charging_end_soc smallint,
    charging_full_charge boolean DEFAULT false NOT NULL,
    charging_location character varying(160),
    external_session_id character varying(160),
    invoice_path character varying(255),
    invoice_name character varying(255),
    invoice_mime character varying(120),
    CONSTRAINT vehicle_cost_invoice_fields_check CHECK (((invoice_path IS NULL) = ((invoice_name IS NULL) AND (invoice_mime IS NULL)))),
    CONSTRAINT vehicle_cost_invoice_mime_check CHECK (((invoice_mime IS NULL) OR ((invoice_mime)::text = ANY (ARRAY[('application/pdf'::character varying)::text, ('image/jpeg'::character varying)::text, ('image/png'::character varying)::text])))),
    CONSTRAINT vehicle_costs_amount_nonnegative_check CHECK ((amount >= (0)::numeric)),
    CONSTRAINT vehicle_costs_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text)),
    CONSTRAINT vehicle_costs_fuel_category_check CHECK ((((category)::text = 'fuel'::text) OR ((fuel_liters IS NULL) AND (fuel_unit_price IS NULL) AND (fuel_odometer_value IS NULL)))),
    CONSTRAINT vehicle_costs_fuel_full_tank_check CHECK (((NOT fuel_full_tank) OR (((category)::text = 'fuel'::text) AND (fuel_liters IS NOT NULL) AND (fuel_odometer_value IS NOT NULL)))),
    CONSTRAINT vehicle_costs_fuel_pair_check CHECK (((fuel_liters IS NULL) = (fuel_unit_price IS NULL))),
    CONSTRAINT vehicle_costs_fuel_values_check CHECK ((((fuel_liters IS NULL) OR (fuel_liters > (0)::numeric)) AND ((fuel_unit_price IS NULL) OR (fuel_unit_price > (0)::numeric)) AND ((fuel_odometer_value IS NULL) OR (fuel_odometer_value >= (0)::numeric)))),
    CONSTRAINT vehicle_costs_charging_category_check CHECK ((((category)::text = 'charging'::text) OR ((charging_kwh IS NULL) AND (charging_unit_price IS NULL) AND (charging_odometer_value IS NULL) AND (charging_charger_type IS NULL) AND (charging_start_soc IS NULL) AND (charging_end_soc IS NULL) AND (NOT charging_full_charge) AND (charging_location IS NULL) AND (external_session_id IS NULL)))),
    CONSTRAINT vehicle_costs_charging_values_check CHECK (((charging_kwh IS NULL) OR (charging_kwh > (0)::numeric)) AND ((charging_unit_price IS NULL) OR (charging_unit_price > (0)::numeric)) AND ((charging_odometer_value IS NULL) OR (charging_odometer_value >= (0)::numeric)) AND ((charging_charger_type IS NULL) OR ((charging_charger_type)::text = ANY (ARRAY['home'::text, 'ac'::text, 'dc'::text]))) AND ((charging_start_soc IS NULL) OR ((charging_start_soc >= 0) AND (charging_start_soc <= 100))) AND ((charging_end_soc IS NULL) OR ((charging_end_soc >= 0) AND (charging_end_soc <= 100)))),
    CONSTRAINT vehicle_costs_charging_full_check CHECK (((NOT charging_full_charge) OR (((category)::text = 'charging'::text) AND (charging_kwh IS NOT NULL) AND (charging_odometer_value IS NOT NULL)))),
    CONSTRAINT vehicle_costs_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL)))),
    CONSTRAINT vehicle_costs_period_check CHECK (((period)::text = ANY (ARRAY[('once'::character varying)::text, ('monthly'::character varying)::text, ('quarterly'::character varying)::text, ('yearly'::character varying)::text]))),
    CONSTRAINT vehicle_costs_period_dates_check CHECK (((period_end IS NULL) OR (period_end >= period_start)))
);


--
-- Name: vehicle_costs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicle_costs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicle_costs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicle_costs_id_seq OWNED BY public.vehicle_costs.id;


--
-- Name: vehicle_insurance_policies; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicle_insurance_policies (
    id bigint NOT NULL,
    vehicle_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    provider character varying(120) NOT NULL,
    coverage_type character varying(40) NOT NULL,
    valid_from date NOT NULL,
    valid_until date NOT NULL,
    note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT vehicle_insurance_dates_check CHECK ((valid_until >= valid_from)),
    CONSTRAINT vehicle_insurance_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL))))
);


--
-- Name: vehicle_insurance_policies_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicle_insurance_policies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicle_insurance_policies_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicle_insurance_policies_id_seq OWNED BY public.vehicle_insurance_policies.id;


--
-- Name: vehicle_maintenance_records; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicle_maintenance_records (
    id bigint NOT NULL,
    vehicle_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    title character varying(160) NOT NULL,
    service_type character varying(40) NOT NULL,
    occurred_on date NOT NULL,
    odometer_value numeric(20,3),
    note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    next_due_on date,
    CONSTRAINT vehicle_maintenance_odometer_nonnegative_check CHECK (((odometer_value IS NULL) OR (odometer_value >= (0)::numeric))),
    CONSTRAINT vehicle_maintenance_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL))))
);


--
-- Name: vehicle_maintenance_records_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicle_maintenance_records_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicle_maintenance_records_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicle_maintenance_records_id_seq OWNED BY public.vehicle_maintenance_records.id;


--
-- Name: vehicle_odometer_readings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicle_odometer_readings (
    id bigint NOT NULL,
    vehicle_id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    is_private boolean DEFAULT true NOT NULL,
    reading_date date NOT NULL,
    value numeric(20,3) NOT NULL,
    note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT vehicle_odometer_nonnegative_check CHECK ((value >= (0)::numeric)),
    CONSTRAINT vehicle_odometer_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL))))
);


--
-- Name: vehicle_odometer_readings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicle_odometer_readings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicle_odometer_readings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicle_odometer_readings_id_seq OWNED BY public.vehicle_odometer_readings.id;


--
-- Name: vehicle_odometer_revisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicle_odometer_revisions (
    id bigint NOT NULL,
    vehicle_odometer_reading_id bigint NOT NULL,
    changed_by_user_id bigint,
    old_reading_date date NOT NULL,
    new_reading_date date NOT NULL,
    old_value numeric(20,3) NOT NULL,
    new_value numeric(20,3) NOT NULL,
    old_note text,
    new_note text,
    reason text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT vehicle_odometer_revisions_nonnegative_check CHECK (((old_value >= (0)::numeric) AND (new_value >= (0)::numeric)))
);


--
-- Name: vehicle_odometer_revisions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicle_odometer_revisions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicle_odometer_revisions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicle_odometer_revisions_id_seq OWNED BY public.vehicle_odometer_revisions.id;


--
-- Name: vehicles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vehicles (
    id bigint NOT NULL,
    owner_user_id bigint,
    created_by_user_id bigint,
    name character varying(120) NOT NULL,
    make character varying(80) NOT NULL,
    model character varying(80) NOT NULL,
    model_year smallint,
    fuel_type character varying(20) NOT NULL,
    odometer_unit character varying(2) DEFAULT 'km'::character varying NOT NULL,
    description character varying(2000),
    is_private boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT vehicles_fuel_type_check CHECK (((fuel_type)::text = ANY (ARRAY[('petrol'::character varying)::text, ('diesel'::character varying)::text, ('hybrid'::character varying)::text, ('electric'::character varying)::text, ('lpg'::character varying)::text, ('other'::character varying)::text]))),
    CONSTRAINT vehicles_model_year_check CHECK (((model_year IS NULL) OR ((model_year >= 1886) AND (model_year <= 2200)))),
    CONSTRAINT vehicles_odometer_unit_check CHECK (((odometer_unit)::text = ANY (ARRAY[('km'::character varying)::text, ('mi'::character varying)::text]))),
    CONSTRAINT vehicles_owner_visibility_check CHECK (((is_private AND (owner_user_id IS NOT NULL)) OR ((NOT is_private) AND (owner_user_id IS NULL))))
);


--
-- Name: vehicles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vehicles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vehicles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vehicles_id_seq OWNED BY public.vehicles.id;


--
-- Name: ai_context_entries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_context_entries ALTER COLUMN id SET DEFAULT nextval('public.ai_context_entries_id_seq'::regclass);


--
-- Name: analytics_widgets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.analytics_widgets ALTER COLUMN id SET DEFAULT nextval('public.analytics_widgets_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: finance_budgets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_budgets ALTER COLUMN id SET DEFAULT nextval('public.finance_budgets_id_seq'::regclass);


--
-- Name: finance_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_categories ALTER COLUMN id SET DEFAULT nextval('public.finance_categories_id_seq'::regclass);


--
-- Name: finance_import_runs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_import_runs ALTER COLUMN id SET DEFAULT nextval('public.finance_import_runs_id_seq'::regclass);


--
-- Name: finance_imported_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions ALTER COLUMN id SET DEFAULT nextval('public.finance_imported_transactions_id_seq'::regclass);


--
-- Name: finance_recurring_entries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_recurring_entries ALTER COLUMN id SET DEFAULT nextval('public.finance_recurring_entries_id_seq'::regclass);


--
-- Name: financial_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions ALTER COLUMN id SET DEFAULT nextval('public.financial_transactions_id_seq'::regclass);


--
-- Name: household_audit_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_audit_events ALTER COLUMN id SET DEFAULT nextval('public.household_audit_events_id_seq'::regclass);


--
-- Name: household_reminders id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_reminders ALTER COLUMN id SET DEFAULT nextval('public.household_reminders_id_seq'::regclass);


--
-- Name: household_task_checklist_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_items ALTER COLUMN id SET DEFAULT nextval('public.household_task_checklist_items_id_seq'::regclass);


--
-- Name: household_task_checklist_occurrences id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences ALTER COLUMN id SET DEFAULT nextval('public.household_task_checklist_occurrences_id_seq'::regclass);


--
-- Name: household_task_completions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_completions ALTER COLUMN id SET DEFAULT nextval('public.household_task_completions_id_seq'::regclass);


--
-- Name: household_tasks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks ALTER COLUMN id SET DEFAULT nextval('public.household_tasks_id_seq'::regclass);


--
-- Name: import_runs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.import_runs ALTER COLUMN id SET DEFAULT nextval('public.import_runs_id_seq'::regclass);


--
-- Name: ingredients id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ingredients ALTER COLUMN id SET DEFAULT nextval('public.ingredients_id_seq'::regclass);


--
-- Name: invitations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitations ALTER COLUMN id SET DEFAULT nextval('public.invitations_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: mcp_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.mcp_access_tokens_id_seq'::regclass);


--
-- Name: meal_plan_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots ALTER COLUMN id SET DEFAULT nextval('public.meal_plan_slots_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: module_user_permissions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.module_user_permissions ALTER COLUMN id SET DEFAULT nextval('public.module_user_permissions_id_seq'::regclass);


--
-- Name: note_folders id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_folders ALTER COLUMN id SET DEFAULT nextval('public.note_folders_id_seq'::regclass);


--
-- Name: note_tags id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_tags ALTER COLUMN id SET DEFAULT nextval('public.note_tags_id_seq'::regclass);


--
-- Name: notes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes ALTER COLUMN id SET DEFAULT nextval('public.notes_id_seq'::regclass);


--
-- Name: pantry_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_items ALTER COLUMN id SET DEFAULT nextval('public.pantry_items_id_seq'::regclass);


--
-- Name: pantry_stock_movements id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_stock_movements ALTER COLUMN id SET DEFAULT nextval('public.pantry_stock_movements_id_seq'::regclass);


--
-- Name: receipt_documents id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents ALTER COLUMN id SET DEFAULT nextval('public.receipt_documents_id_seq'::regclass);


--
-- Name: recipe_ingredients id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_ingredients ALTER COLUMN id SET DEFAULT nextval('public.recipe_ingredients_id_seq'::regclass);


--
-- Name: recipes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipes ALTER COLUMN id SET DEFAULT nextval('public.recipes_id_seq'::regclass);


--
-- Name: resource_user_permissions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.resource_user_permissions ALTER COLUMN id SET DEFAULT nextval('public.resource_user_permissions_id_seq'::regclass);


--
-- Name: shopping_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items ALTER COLUMN id SET DEFAULT nextval('public.shopping_items_id_seq'::regclass);


--
-- Name: shopping_list_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_list_events ALTER COLUMN id SET DEFAULT nextval('public.shopping_list_events_id_seq'::regclass);


--
-- Name: shopping_lists id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_lists ALTER COLUMN id SET DEFAULT nextval('public.shopping_lists_id_seq'::regclass);


--
-- Name: tracker_definitions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_definitions ALTER COLUMN id SET DEFAULT nextval('public.tracker_definitions_id_seq'::regclass);


--
-- Name: tracker_entries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entries ALTER COLUMN id SET DEFAULT nextval('public.tracker_entries_id_seq'::regclass);


--
-- Name: tracker_entry_values id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entry_values ALTER COLUMN id SET DEFAULT nextval('public.tracker_entry_values_id_seq'::regclass);


--
-- Name: tracker_fields id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_fields ALTER COLUMN id SET DEFAULT nextval('public.tracker_fields_id_seq'::regclass);


--
-- Name: tracker_schema_revisions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_schema_revisions ALTER COLUMN id SET DEFAULT nextval('public.tracker_schema_revisions_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: utility_meters id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_meters ALTER COLUMN id SET DEFAULT nextval('public.utility_meters_id_seq'::regclass);


--
-- Name: utility_reading_revisions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_reading_revisions ALTER COLUMN id SET DEFAULT nextval('public.utility_reading_revisions_id_seq'::regclass);


--
-- Name: utility_readings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings ALTER COLUMN id SET DEFAULT nextval('public.utility_readings_id_seq'::regclass);


--
-- Name: vehicle_costs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_costs ALTER COLUMN id SET DEFAULT nextval('public.vehicle_costs_id_seq'::regclass);


--
-- Name: vehicle_insurance_policies id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_insurance_policies ALTER COLUMN id SET DEFAULT nextval('public.vehicle_insurance_policies_id_seq'::regclass);


--
-- Name: vehicle_maintenance_records id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_maintenance_records ALTER COLUMN id SET DEFAULT nextval('public.vehicle_maintenance_records_id_seq'::regclass);


--
-- Name: vehicle_odometer_readings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings ALTER COLUMN id SET DEFAULT nextval('public.vehicle_odometer_readings_id_seq'::regclass);


--
-- Name: vehicle_odometer_revisions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_revisions ALTER COLUMN id SET DEFAULT nextval('public.vehicle_odometer_revisions_id_seq'::regclass);


--
-- Name: vehicles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicles ALTER COLUMN id SET DEFAULT nextval('public.vehicles_id_seq'::regclass);


--
-- Name: ai_context_entries ai_context_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_context_entries
    ADD CONSTRAINT ai_context_entries_pkey PRIMARY KEY (id);


--
-- Name: analytics_widgets analytics_widgets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.analytics_widgets
    ADD CONSTRAINT analytics_widgets_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: finance_budgets finance_budgets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_budgets
    ADD CONSTRAINT finance_budgets_pkey PRIMARY KEY (id);


--
-- Name: finance_categories finance_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_categories
    ADD CONSTRAINT finance_categories_pkey PRIMARY KEY (id);


--
-- Name: finance_import_runs finance_import_runs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_import_runs
    ADD CONSTRAINT finance_import_runs_pkey PRIMARY KEY (id);


--
-- Name: finance_import_runs finance_import_user_idempotency_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_import_runs
    ADD CONSTRAINT finance_import_user_idempotency_unique UNIQUE (user_id, idempotency_key);


--
-- Name: finance_imported_transactions finance_imported_transactions_financial_transaction_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions
    ADD CONSTRAINT finance_imported_transactions_financial_transaction_id_unique UNIQUE (financial_transaction_id);


--
-- Name: finance_imported_transactions finance_imported_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions
    ADD CONSTRAINT finance_imported_transactions_pkey PRIMARY KEY (id);


--
-- Name: finance_imported_transactions finance_imported_user_fingerprint_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions
    ADD CONSTRAINT finance_imported_user_fingerprint_unique UNIQUE (user_id, source_fingerprint);


--
-- Name: finance_recurring_entries finance_recurring_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_recurring_entries
    ADD CONSTRAINT finance_recurring_entries_pkey PRIMARY KEY (id);


--
-- Name: financial_transactions finance_recurring_occurrence_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT finance_recurring_occurrence_unique UNIQUE (finance_recurring_entry_id, recurring_occurrence_on);


--
-- Name: financial_transactions financial_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT financial_transactions_pkey PRIMARY KEY (id);


--
-- Name: household_audit_events household_audit_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_audit_events
    ADD CONSTRAINT household_audit_events_pkey PRIMARY KEY (id);


--
-- Name: household_reminders household_reminders_occurrence_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_reminders
    ADD CONSTRAINT household_reminders_occurrence_unique UNIQUE (recipient_user_id, source_module, source_type, source_id, occurrence_key);


--
-- Name: household_reminders household_reminders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_reminders
    ADD CONSTRAINT household_reminders_pkey PRIMARY KEY (id);


--
-- Name: household_settings household_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_settings
    ADD CONSTRAINT household_settings_pkey PRIMARY KEY (id);


--
-- Name: household_task_checklist_items household_task_checklist_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_items
    ADD CONSTRAINT household_task_checklist_items_pkey PRIMARY KEY (id);


--
-- Name: household_task_checklist_occurrences household_task_checklist_occurrences_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences
    ADD CONSTRAINT household_task_checklist_occurrences_pkey PRIMARY KEY (id);


--
-- Name: household_task_completions household_task_completions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_completions
    ADD CONSTRAINT household_task_completions_pkey PRIMARY KEY (id);


--
-- Name: household_task_completions household_task_completions_task_id_occurrence_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_completions
    ADD CONSTRAINT household_task_completions_task_id_occurrence_number_unique UNIQUE (task_id, occurrence_number);


--
-- Name: household_tasks household_tasks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks
    ADD CONSTRAINT household_tasks_pkey PRIMARY KEY (id);


--
-- Name: import_runs import_runs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.import_runs
    ADD CONSTRAINT import_runs_pkey PRIMARY KEY (id);


--
-- Name: import_runs import_runs_user_idempotency_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.import_runs
    ADD CONSTRAINT import_runs_user_idempotency_unique UNIQUE (user_id, idempotency_key);


--
-- Name: ingredients ingredients_normalized_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ingredients
    ADD CONSTRAINT ingredients_normalized_name_unique UNIQUE (normalized_name);


--
-- Name: ingredients ingredients_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ingredients
    ADD CONSTRAINT ingredients_pkey PRIMARY KEY (id);


--
-- Name: invitations invitations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitations
    ADD CONSTRAINT invitations_pkey PRIMARY KEY (id);


--
-- Name: invitations invitations_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitations
    ADD CONSTRAINT invitations_token_hash_unique UNIQUE (token_hash);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: mcp_access_tokens mcp_access_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_access_tokens
    ADD CONSTRAINT mcp_access_tokens_pkey PRIMARY KEY (id);


--
-- Name: mcp_access_tokens mcp_access_tokens_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_access_tokens
    ADD CONSTRAINT mcp_access_tokens_token_hash_unique UNIQUE (token_hash);


--
-- Name: mcp_action_previews mcp_action_previews_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_action_previews
    ADD CONSTRAINT mcp_action_previews_pkey PRIMARY KEY (id);


--
-- Name: mcp_action_previews mcp_action_token_idempotency_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_action_previews
    ADD CONSTRAINT mcp_action_token_idempotency_unique UNIQUE (mcp_access_token_id, idempotency_key);


--
-- Name: meal_plan_slots meal_plan_scope_date_meal_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_scope_date_meal_unique UNIQUE (scope_key, planned_for, meal_type);


--
-- Name: meal_plan_slots meal_plan_slots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_slots_pkey PRIMARY KEY (id);


--
-- Name: meal_plan_slots meal_plan_slots_source_reference_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_slots_source_reference_unique UNIQUE (owner_user_id, source_system, source_id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: module_states module_states_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.module_states
    ADD CONSTRAINT module_states_pkey PRIMARY KEY (module_key);


--
-- Name: module_user_permissions module_user_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.module_user_permissions
    ADD CONSTRAINT module_user_permissions_pkey PRIMARY KEY (id);


--
-- Name: module_user_permissions module_user_permissions_user_id_module_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.module_user_permissions
    ADD CONSTRAINT module_user_permissions_user_id_module_key_unique UNIQUE (user_id, module_key);


--
-- Name: note_folders note_folders_owner_user_id_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_folders
    ADD CONSTRAINT note_folders_owner_user_id_name_unique UNIQUE (owner_user_id, name);


--
-- Name: note_folders note_folders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_folders
    ADD CONSTRAINT note_folders_pkey PRIMARY KEY (id);


--
-- Name: note_note_tag note_note_tag_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_note_tag
    ADD CONSTRAINT note_note_tag_pkey PRIMARY KEY (note_id, note_tag_id);


--
-- Name: note_tags note_tags_owner_user_id_normalized_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_tags
    ADD CONSTRAINT note_tags_owner_user_id_normalized_name_unique UNIQUE (owner_user_id, normalized_name);


--
-- Name: note_tags note_tags_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_tags
    ADD CONSTRAINT note_tags_pkey PRIMARY KEY (id);


--
-- Name: notes notes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes
    ADD CONSTRAINT notes_pkey PRIMARY KEY (id);


--
-- Name: pantry_items pantry_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_items
    ADD CONSTRAINT pantry_items_pkey PRIMARY KEY (id);


--
-- Name: pantry_stock_movements pantry_stock_movements_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_stock_movements
    ADD CONSTRAINT pantry_stock_movements_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: receipt_documents receipt_documents_file_path_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_file_path_unique UNIQUE (file_path);


--
-- Name: receipt_documents receipt_documents_owner_idempotency_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_owner_idempotency_unique UNIQUE (owner_user_id, idempotency_key);


--
-- Name: receipt_documents receipt_documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_pkey PRIMARY KEY (id);


--
-- Name: recipe_favorites recipe_favorites_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_favorites
    ADD CONSTRAINT recipe_favorites_pkey PRIMARY KEY (recipe_id, user_id);


--
-- Name: recipe_ingredients recipe_ingredients_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_ingredients
    ADD CONSTRAINT recipe_ingredients_pkey PRIMARY KEY (id);


--
-- Name: recipe_ingredients recipe_ingredients_recipe_id_position_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_ingredients
    ADD CONSTRAINT recipe_ingredients_recipe_id_position_unique UNIQUE (recipe_id, "position");


--
-- Name: recipes recipes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipes
    ADD CONSTRAINT recipes_pkey PRIMARY KEY (id);


--
-- Name: recipes recipes_source_reference_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipes
    ADD CONSTRAINT recipes_source_reference_unique UNIQUE (owner_user_id, source_system, source_id);


--
-- Name: resource_user_permissions resource_user_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.resource_user_permissions
    ADD CONSTRAINT resource_user_permissions_pkey PRIMARY KEY (id);


--
-- Name: resource_user_permissions resource_user_permissions_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.resource_user_permissions
    ADD CONSTRAINT resource_user_permissions_unique UNIQUE (resource_type, resource_id, user_id, capability);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: shopping_items shopping_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items
    ADD CONSTRAINT shopping_items_pkey PRIMARY KEY (id);


--
-- Name: shopping_list_events shopping_list_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_list_events
    ADD CONSTRAINT shopping_list_events_pkey PRIMARY KEY (id);


--
-- Name: shopping_lists shopping_lists_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_lists
    ADD CONSTRAINT shopping_lists_pkey PRIMARY KEY (id);


--
-- Name: household_task_checklist_occurrences task_checklist_item_occurrence_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences
    ADD CONSTRAINT task_checklist_item_occurrence_unique UNIQUE (checklist_item_id, task_occurrence_number);


--
-- Name: tracker_definitions tracker_definitions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_definitions
    ADD CONSTRAINT tracker_definitions_pkey PRIMARY KEY (id);


--
-- Name: tracker_entries tracker_entries_attachment_path_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entries
    ADD CONSTRAINT tracker_entries_attachment_path_unique UNIQUE (attachment_path);


--
-- Name: tracker_entries tracker_entries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entries
    ADD CONSTRAINT tracker_entries_pkey PRIMARY KEY (id);


--
-- Name: tracker_entry_values tracker_entry_values_entry_field_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entry_values
    ADD CONSTRAINT tracker_entry_values_entry_field_unique UNIQUE (tracker_entry_id, tracker_field_id);


--
-- Name: tracker_entry_values tracker_entry_values_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entry_values
    ADD CONSTRAINT tracker_entry_values_pkey PRIMARY KEY (id);


--
-- Name: tracker_fields tracker_fields_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_fields
    ADD CONSTRAINT tracker_fields_pkey PRIMARY KEY (id);


--
-- Name: tracker_fields tracker_fields_tracker_definition_id_field_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_fields
    ADD CONSTRAINT tracker_fields_tracker_definition_id_field_key_unique UNIQUE (tracker_definition_id, field_key);


--
-- Name: tracker_schema_revisions tracker_schema_revisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_schema_revisions
    ADD CONSTRAINT tracker_schema_revisions_pkey PRIMARY KEY (id);


--
-- Name: tracker_schema_revisions tracker_schema_revisions_tracker_definition_id_version_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_schema_revisions
    ADD CONSTRAINT tracker_schema_revisions_tracker_definition_id_version_unique UNIQUE (tracker_definition_id, version);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: utility_meters utility_meters_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_meters
    ADD CONSTRAINT utility_meters_pkey PRIMARY KEY (id);


--
-- Name: utility_reading_revisions utility_reading_revisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_reading_revisions
    ADD CONSTRAINT utility_reading_revisions_pkey PRIMARY KEY (id);


--
-- Name: utility_readings utility_readings_meter_date_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings
    ADD CONSTRAINT utility_readings_meter_date_unique UNIQUE (utility_meter_id, reading_date);


--
-- Name: utility_readings utility_readings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings
    ADD CONSTRAINT utility_readings_pkey PRIMARY KEY (id);


--
-- Name: vehicle_costs vehicle_costs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_costs
    ADD CONSTRAINT vehicle_costs_pkey PRIMARY KEY (id);


--
-- Name: vehicle_insurance_policies vehicle_insurance_policies_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_insurance_policies
    ADD CONSTRAINT vehicle_insurance_policies_pkey PRIMARY KEY (id);


--
-- Name: vehicle_maintenance_records vehicle_maintenance_records_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_maintenance_records
    ADD CONSTRAINT vehicle_maintenance_records_pkey PRIMARY KEY (id);


--
-- Name: vehicle_odometer_readings vehicle_odometer_readings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings
    ADD CONSTRAINT vehicle_odometer_readings_pkey PRIMARY KEY (id);


--
-- Name: vehicle_odometer_revisions vehicle_odometer_revisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_revisions
    ADD CONSTRAINT vehicle_odometer_revisions_pkey PRIMARY KEY (id);


--
-- Name: vehicle_odometer_readings vehicle_odometer_vehicle_date_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings
    ADD CONSTRAINT vehicle_odometer_vehicle_date_unique UNIQUE (vehicle_id, reading_date);


--
-- Name: vehicles vehicles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_pkey PRIMARY KEY (id);


--
-- Name: ai_context_lookup_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ai_context_lookup_idx ON public.ai_context_entries USING btree (owner_user_id, scope, project_key, enabled);


--
-- Name: analytics_widgets_user_metric_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX analytics_widgets_user_metric_index ON public.analytics_widgets USING btree (user_id, metric_key);


--
-- Name: analytics_widgets_user_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX analytics_widgets_user_order_index ON public.analytics_widgets USING btree (user_id, "position", id);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: finance_budgets_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_budgets_is_private_owner_user_id_index ON public.finance_budgets USING btree (is_private, owner_user_id);


--
-- Name: finance_budgets_period_start_currency_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_budgets_period_start_currency_index ON public.finance_budgets USING btree (period_start, currency);


--
-- Name: finance_budgets_private_period_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX finance_budgets_private_period_unique ON public.finance_budgets USING btree (owner_user_id, finance_category_id, period_start, currency) WHERE (is_private = true);


--
-- Name: finance_budgets_shared_period_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX finance_budgets_shared_period_unique ON public.finance_budgets USING btree (finance_category_id, period_start, currency) WHERE (is_private = false);


--
-- Name: finance_categories_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_categories_is_private_owner_user_id_index ON public.finance_categories USING btree (is_private, owner_user_id);


--
-- Name: finance_categories_private_name_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX finance_categories_private_name_unique ON public.finance_categories USING btree (owner_user_id, type, lower((name)::text)) WHERE (is_private = true);


--
-- Name: finance_categories_shared_name_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX finance_categories_shared_name_unique ON public.finance_categories USING btree (type, lower((name)::text)) WHERE (is_private = false);


--
-- Name: finance_categories_type_name_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_categories_type_name_index ON public.finance_categories USING btree (type, name);


--
-- Name: finance_recurring_entries_is_active_next_due_on_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_recurring_entries_is_active_next_due_on_index ON public.finance_recurring_entries USING btree (is_active, next_due_on);


--
-- Name: finance_recurring_entries_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX finance_recurring_entries_is_private_owner_user_id_index ON public.finance_recurring_entries USING btree (is_private, owner_user_id);


--
-- Name: financial_transactions_finance_category_id_currency_occurred_on; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX financial_transactions_finance_category_id_currency_occurred_on ON public.financial_transactions USING btree (finance_category_id, currency, occurred_on);


--
-- Name: financial_transactions_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX financial_transactions_is_private_owner_user_id_index ON public.financial_transactions USING btree (is_private, owner_user_id);


--
-- Name: financial_transactions_occurred_on_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX financial_transactions_occurred_on_id_index ON public.financial_transactions USING btree (occurred_on, id);


--
-- Name: household_audit_events_actor_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_audit_events_actor_user_id_index ON public.household_audit_events USING btree (actor_user_id);


--
-- Name: household_audit_events_created_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_audit_events_created_at_id_index ON public.household_audit_events USING btree (created_at, id);


--
-- Name: household_audit_events_subject_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_audit_events_subject_user_id_index ON public.household_audit_events USING btree (subject_user_id);


--
-- Name: household_reminders_inbox_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_reminders_inbox_index ON public.household_reminders USING btree (recipient_user_id, dismissed_at, due_on);


--
-- Name: household_reminders_source_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_reminders_source_index ON public.household_reminders USING btree (source_module, source_type, source_id);


--
-- Name: household_task_checklist_items_task_id_position_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_task_checklist_items_task_id_position_id_index ON public.household_task_checklist_items USING btree (task_id, "position", id);


--
-- Name: household_task_completions_task_id_completed_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_task_completions_task_id_completed_at_id_index ON public.household_task_completions USING btree (task_id, completed_at, id);


--
-- Name: household_tasks_assignee_user_id_is_completed_due_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_tasks_assignee_user_id_is_completed_due_at_index ON public.household_tasks USING btree (assignee_user_id, is_completed, due_at);


--
-- Name: household_tasks_is_private_owner_user_id_is_completed_due_at_in; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_tasks_is_private_owner_user_id_is_completed_due_at_in ON public.household_tasks USING btree (is_private, owner_user_id, is_completed, due_at);


--
-- Name: household_tasks_updated_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX household_tasks_updated_at_id_index ON public.household_tasks USING btree (updated_at, id);


--
-- Name: import_runs_meter_created_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX import_runs_meter_created_index ON public.import_runs USING btree (utility_meter_id, created_at);


--
-- Name: invitations_pending_email_normalized_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX invitations_pending_email_normalized_unique ON public.invitations USING btree (lower(TRIM(BOTH FROM email))) WHERE ((accepted_at IS NULL) AND (revoked_at IS NULL));


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: mcp_access_tokens_user_id_revoked_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX mcp_access_tokens_user_id_revoked_at_index ON public.mcp_access_tokens USING btree (user_id, revoked_at);


--
-- Name: mcp_action_previews_user_id_state_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX mcp_action_previews_user_id_state_expires_at_index ON public.mcp_action_previews USING btree (user_id, state, expires_at);


--
-- Name: meal_plan_slots_planned_for_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX meal_plan_slots_planned_for_is_private_owner_user_id_index ON public.meal_plan_slots USING btree (planned_for, is_private, owner_user_id);


--
-- Name: meal_plan_slots_recipe_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX meal_plan_slots_recipe_id_index ON public.meal_plan_slots USING btree (recipe_id);


--
-- Name: module_user_permissions_module_key_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX module_user_permissions_module_key_user_id_index ON public.module_user_permissions USING btree (module_key, user_id);


--
-- Name: note_note_tag_note_tag_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX note_note_tag_note_tag_id_index ON public.note_note_tag USING btree (note_tag_id);


--
-- Name: notes_owner_user_id_archived_at_updated_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notes_owner_user_id_archived_at_updated_at_index ON public.notes USING btree (owner_user_id, archived_at, updated_at);


--
-- Name: notes_shared_with_household_archived_at_updated_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notes_shared_with_household_archived_at_updated_at_index ON public.notes USING btree (shared_with_household, archived_at, updated_at);


--
-- Name: pantry_items_best_before_on_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pantry_items_best_before_on_id_index ON public.pantry_items USING btree (best_before_on, id);


--
-- Name: pantry_items_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pantry_items_is_private_owner_user_id_index ON public.pantry_items USING btree (is_private, owner_user_id);


--
-- Name: pantry_stock_movements_pantry_item_id_created_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX pantry_stock_movements_pantry_item_id_created_at_id_index ON public.pantry_stock_movements USING btree (pantry_item_id, created_at, id);


--
-- Name: receipt_documents_owner_created_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX receipt_documents_owner_created_index ON public.receipt_documents USING btree (owner_user_id, created_at);


--
-- Name: recipes_category_title_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recipes_category_title_index ON public.recipes USING btree (category, title);


--
-- Name: recipes_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recipes_is_private_owner_user_id_index ON public.recipes USING btree (is_private, owner_user_id);


--
-- Name: resource_user_permissions_resource_type_resource_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX resource_user_permissions_resource_type_resource_id_index ON public.resource_user_permissions USING btree (resource_type, resource_id);


--
-- Name: resource_user_permissions_user_id_capability_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX resource_user_permissions_user_id_capability_index ON public.resource_user_permissions USING btree (user_id, capability);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: shopping_items_shopping_list_id_is_checked_sort_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX shopping_items_shopping_list_id_is_checked_sort_order_id_index ON public.shopping_items USING btree (shopping_list_id, is_checked, sort_order, id);


--
-- Name: shopping_list_events_shopping_list_id_created_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX shopping_list_events_shopping_list_id_created_at_id_index ON public.shopping_list_events USING btree (shopping_list_id, created_at, id);


--
-- Name: shopping_lists_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX shopping_lists_is_private_owner_user_id_index ON public.shopping_lists USING btree (is_private, owner_user_id);


--
-- Name: shopping_lists_updated_at_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX shopping_lists_updated_at_id_index ON public.shopping_lists USING btree (updated_at, id);


--
-- Name: task_checklist_occurrence_due_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX task_checklist_occurrence_due_index ON public.household_task_checklist_occurrences USING btree (due_at, completed_at);


--
-- Name: task_checklist_occurrence_state_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX task_checklist_occurrence_state_index ON public.household_task_checklist_occurrences USING btree (task_id, task_occurrence_number, completed_at);


--
-- Name: tracker_definitions_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tracker_definitions_is_private_owner_user_id_index ON public.tracker_definitions USING btree (is_private, owner_user_id);


--
-- Name: tracker_entries_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tracker_entries_history_index ON public.tracker_entries USING btree (tracker_definition_id, recorded_at, id);


--
-- Name: tracker_entries_owner_user_id_tracker_definition_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tracker_entries_owner_user_id_tracker_definition_id_index ON public.tracker_entries USING btree (owner_user_id, tracker_definition_id);


--
-- Name: tracker_entry_values_tracker_field_id_decimal_value_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tracker_entry_values_tracker_field_id_decimal_value_index ON public.tracker_entry_values USING btree (tracker_field_id, decimal_value);


--
-- Name: tracker_fields_active_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tracker_fields_active_order_index ON public.tracker_fields USING btree (tracker_definition_id, retired_version, sort_order);


--
-- Name: users_email_normalized_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_email_normalized_unique ON public.users USING btree (lower(TRIM(BOTH FROM email)));


--
-- Name: utility_meters_created_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_meters_created_by_user_id_index ON public.utility_meters USING btree (created_by_user_id);


--
-- Name: utility_meters_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_meters_is_private_owner_user_id_index ON public.utility_meters USING btree (is_private, owner_user_id);


--
-- Name: utility_meters_meter_type_name_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_meters_meter_type_name_index ON public.utility_meters USING btree (meter_type, name);


--
-- Name: utility_meters_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_meters_owner_user_id_index ON public.utility_meters USING btree (owner_user_id);


--
-- Name: utility_reading_revisions_changed_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_reading_revisions_changed_by_user_id_index ON public.utility_reading_revisions USING btree (changed_by_user_id);


--
-- Name: utility_reading_revisions_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_reading_revisions_history_index ON public.utility_reading_revisions USING btree (utility_reading_id, created_at, id);


--
-- Name: utility_readings_created_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_readings_created_by_user_id_index ON public.utility_readings USING btree (created_by_user_id);


--
-- Name: utility_readings_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_readings_history_index ON public.utility_readings USING btree (utility_meter_id, reading_date, id);


--
-- Name: utility_readings_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_readings_is_private_owner_user_id_index ON public.utility_readings USING btree (is_private, owner_user_id);


--
-- Name: utility_readings_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX utility_readings_owner_user_id_index ON public.utility_readings USING btree (owner_user_id);


--
-- Name: vehicle_costs_currency_category_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_costs_currency_category_index ON public.vehicle_costs USING btree (currency, category);

CREATE UNIQUE INDEX vehicle_costs_vehicle_id_external_session_id_unique ON public.vehicle_costs USING btree (vehicle_id, external_session_id);


--
-- Name: vehicle_costs_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_costs_is_private_owner_user_id_index ON public.vehicle_costs USING btree (is_private, owner_user_id);


--
-- Name: vehicle_costs_period_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_costs_period_index ON public.vehicle_costs USING btree (vehicle_id, period_start, id);


--
-- Name: vehicle_insurance_expiry_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_insurance_expiry_index ON public.vehicle_insurance_policies USING btree (vehicle_id, valid_until, id);


--
-- Name: vehicle_insurance_policies_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_insurance_policies_is_private_owner_user_id_index ON public.vehicle_insurance_policies USING btree (is_private, owner_user_id);


--
-- Name: vehicle_maintenance_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_maintenance_history_index ON public.vehicle_maintenance_records USING btree (vehicle_id, occurred_on, id);


--
-- Name: vehicle_maintenance_records_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_maintenance_records_is_private_owner_user_id_index ON public.vehicle_maintenance_records USING btree (is_private, owner_user_id);


--
-- Name: vehicle_maintenance_records_next_due_on_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_maintenance_records_next_due_on_index ON public.vehicle_maintenance_records USING btree (next_due_on);


--
-- Name: vehicle_odometer_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_odometer_history_index ON public.vehicle_odometer_readings USING btree (vehicle_id, reading_date, id);


--
-- Name: vehicle_odometer_readings_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_odometer_readings_is_private_owner_user_id_index ON public.vehicle_odometer_readings USING btree (is_private, owner_user_id);


--
-- Name: vehicle_odometer_readings_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_odometer_readings_owner_user_id_index ON public.vehicle_odometer_readings USING btree (owner_user_id);


--
-- Name: vehicle_odometer_revisions_history_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicle_odometer_revisions_history_index ON public.vehicle_odometer_revisions USING btree (vehicle_odometer_reading_id, created_at, id);


--
-- Name: vehicles_created_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicles_created_by_user_id_index ON public.vehicles USING btree (created_by_user_id);


--
-- Name: vehicles_is_private_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicles_is_private_owner_user_id_index ON public.vehicles USING btree (is_private, owner_user_id);


--
-- Name: vehicles_make_model_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vehicles_make_model_index ON public.vehicles USING btree (make, model);


--
-- Name: ai_context_entries ai_context_entries_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_context_entries
    ADD CONSTRAINT ai_context_entries_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: analytics_widgets analytics_widgets_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.analytics_widgets
    ADD CONSTRAINT analytics_widgets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: finance_budgets finance_budgets_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_budgets
    ADD CONSTRAINT finance_budgets_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: finance_budgets finance_budgets_finance_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_budgets
    ADD CONSTRAINT finance_budgets_finance_category_id_foreign FOREIGN KEY (finance_category_id) REFERENCES public.finance_categories(id) ON DELETE RESTRICT;


--
-- Name: finance_budgets finance_budgets_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_budgets
    ADD CONSTRAINT finance_budgets_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: finance_categories finance_categories_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_categories
    ADD CONSTRAINT finance_categories_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: finance_categories finance_categories_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_categories
    ADD CONSTRAINT finance_categories_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: finance_import_runs finance_import_runs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_import_runs
    ADD CONSTRAINT finance_import_runs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: finance_imported_transactions finance_imported_transactions_financial_transaction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions
    ADD CONSTRAINT finance_imported_transactions_financial_transaction_id_foreign FOREIGN KEY (financial_transaction_id) REFERENCES public.financial_transactions(id) ON DELETE CASCADE;


--
-- Name: finance_imported_transactions finance_imported_transactions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_imported_transactions
    ADD CONSTRAINT finance_imported_transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: finance_recurring_entries finance_recurring_entries_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_recurring_entries
    ADD CONSTRAINT finance_recurring_entries_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: finance_recurring_entries finance_recurring_entries_finance_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_recurring_entries
    ADD CONSTRAINT finance_recurring_entries_finance_category_id_foreign FOREIGN KEY (finance_category_id) REFERENCES public.finance_categories(id) ON DELETE RESTRICT;


--
-- Name: finance_recurring_entries finance_recurring_entries_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.finance_recurring_entries
    ADD CONSTRAINT finance_recurring_entries_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: financial_transactions financial_transactions_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT financial_transactions_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: financial_transactions financial_transactions_finance_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT financial_transactions_finance_category_id_foreign FOREIGN KEY (finance_category_id) REFERENCES public.finance_categories(id) ON DELETE RESTRICT;


--
-- Name: financial_transactions financial_transactions_finance_recurring_entry_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT financial_transactions_finance_recurring_entry_id_foreign FOREIGN KEY (finance_recurring_entry_id) REFERENCES public.finance_recurring_entries(id) ON DELETE SET NULL;


--
-- Name: financial_transactions financial_transactions_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.financial_transactions
    ADD CONSTRAINT financial_transactions_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: household_reminders household_reminders_recipient_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_reminders
    ADD CONSTRAINT household_reminders_recipient_user_id_foreign FOREIGN KEY (recipient_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: household_task_checklist_items household_task_checklist_items_task_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_items
    ADD CONSTRAINT household_task_checklist_items_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.household_tasks(id) ON DELETE CASCADE;


--
-- Name: household_task_checklist_occurrences household_task_checklist_occurrences_checklist_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences
    ADD CONSTRAINT household_task_checklist_occurrences_checklist_item_id_foreign FOREIGN KEY (checklist_item_id) REFERENCES public.household_task_checklist_items(id) ON DELETE SET NULL;


--
-- Name: household_task_checklist_occurrences household_task_checklist_occurrences_completed_by_user_id_forei; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences
    ADD CONSTRAINT household_task_checklist_occurrences_completed_by_user_id_forei FOREIGN KEY (completed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: household_task_checklist_occurrences household_task_checklist_occurrences_task_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_checklist_occurrences
    ADD CONSTRAINT household_task_checklist_occurrences_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.household_tasks(id) ON DELETE CASCADE;


--
-- Name: household_task_completions household_task_completions_completed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_completions
    ADD CONSTRAINT household_task_completions_completed_by_user_id_foreign FOREIGN KEY (completed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: household_task_completions household_task_completions_task_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_task_completions
    ADD CONSTRAINT household_task_completions_task_id_foreign FOREIGN KEY (task_id) REFERENCES public.household_tasks(id) ON DELETE CASCADE;


--
-- Name: household_tasks household_tasks_assignee_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks
    ADD CONSTRAINT household_tasks_assignee_user_id_foreign FOREIGN KEY (assignee_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: household_tasks household_tasks_completed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks
    ADD CONSTRAINT household_tasks_completed_by_user_id_foreign FOREIGN KEY (completed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: household_tasks household_tasks_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks
    ADD CONSTRAINT household_tasks_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: household_tasks household_tasks_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.household_tasks
    ADD CONSTRAINT household_tasks_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: import_runs import_runs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.import_runs
    ADD CONSTRAINT import_runs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: import_runs import_runs_utility_meter_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.import_runs
    ADD CONSTRAINT import_runs_utility_meter_id_foreign FOREIGN KEY (utility_meter_id) REFERENCES public.utility_meters(id) ON DELETE CASCADE;


--
-- Name: ingredients ingredients_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ingredients
    ADD CONSTRAINT ingredients_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: invitations invitations_invited_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitations
    ADD CONSTRAINT invitations_invited_by_foreign FOREIGN KEY (invited_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: mcp_access_tokens mcp_access_tokens_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_access_tokens
    ADD CONSTRAINT mcp_access_tokens_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: mcp_action_previews mcp_action_previews_mcp_access_token_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_action_previews
    ADD CONSTRAINT mcp_action_previews_mcp_access_token_id_foreign FOREIGN KEY (mcp_access_token_id) REFERENCES public.mcp_access_tokens(id) ON DELETE CASCADE;


--
-- Name: mcp_action_previews mcp_action_previews_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.mcp_action_previews
    ADD CONSTRAINT mcp_action_previews_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: meal_plan_slots meal_plan_slots_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_slots_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: meal_plan_slots meal_plan_slots_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_slots_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: meal_plan_slots meal_plan_slots_recipe_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plan_slots
    ADD CONSTRAINT meal_plan_slots_recipe_id_foreign FOREIGN KEY (recipe_id) REFERENCES public.recipes(id) ON DELETE SET NULL;


--
-- Name: module_user_permissions module_user_permissions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.module_user_permissions
    ADD CONSTRAINT module_user_permissions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: note_folders note_folders_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_folders
    ADD CONSTRAINT note_folders_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: note_note_tag note_note_tag_note_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_note_tag
    ADD CONSTRAINT note_note_tag_note_id_foreign FOREIGN KEY (note_id) REFERENCES public.notes(id) ON DELETE CASCADE;


--
-- Name: note_note_tag note_note_tag_note_tag_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_note_tag
    ADD CONSTRAINT note_note_tag_note_tag_id_foreign FOREIGN KEY (note_tag_id) REFERENCES public.note_tags(id) ON DELETE CASCADE;


--
-- Name: note_tags note_tags_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.note_tags
    ADD CONSTRAINT note_tags_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: notes notes_folder_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes
    ADD CONSTRAINT notes_folder_id_foreign FOREIGN KEY (folder_id) REFERENCES public.note_folders(id) ON DELETE SET NULL;


--
-- Name: notes notes_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notes
    ADD CONSTRAINT notes_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: pantry_items pantry_items_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_items
    ADD CONSTRAINT pantry_items_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: pantry_items pantry_items_ingredient_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_items
    ADD CONSTRAINT pantry_items_ingredient_id_foreign FOREIGN KEY (ingredient_id) REFERENCES public.ingredients(id) ON DELETE SET NULL;


--
-- Name: pantry_items pantry_items_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_items
    ADD CONSTRAINT pantry_items_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: pantry_stock_movements pantry_stock_movements_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_stock_movements
    ADD CONSTRAINT pantry_stock_movements_actor_user_id_foreign FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: pantry_stock_movements pantry_stock_movements_pantry_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pantry_stock_movements
    ADD CONSTRAINT pantry_stock_movements_pantry_item_id_foreign FOREIGN KEY (pantry_item_id) REFERENCES public.pantry_items(id) ON DELETE CASCADE;


--
-- Name: receipt_documents receipt_documents_financial_transaction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_financial_transaction_id_foreign FOREIGN KEY (financial_transaction_id) REFERENCES public.financial_transactions(id) ON DELETE SET NULL;


--
-- Name: receipt_documents receipt_documents_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: receipt_documents receipt_documents_vehicle_cost_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.receipt_documents
    ADD CONSTRAINT receipt_documents_vehicle_cost_id_foreign FOREIGN KEY (vehicle_cost_id) REFERENCES public.vehicle_costs(id) ON DELETE SET NULL;


--
-- Name: recipe_favorites recipe_favorites_recipe_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_favorites
    ADD CONSTRAINT recipe_favorites_recipe_id_foreign FOREIGN KEY (recipe_id) REFERENCES public.recipes(id) ON DELETE CASCADE;


--
-- Name: recipe_favorites recipe_favorites_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_favorites
    ADD CONSTRAINT recipe_favorites_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: recipe_ingredients recipe_ingredients_ingredient_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_ingredients
    ADD CONSTRAINT recipe_ingredients_ingredient_id_foreign FOREIGN KEY (ingredient_id) REFERENCES public.ingredients(id) ON DELETE SET NULL;


--
-- Name: recipe_ingredients recipe_ingredients_recipe_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipe_ingredients
    ADD CONSTRAINT recipe_ingredients_recipe_id_foreign FOREIGN KEY (recipe_id) REFERENCES public.recipes(id) ON DELETE CASCADE;


--
-- Name: recipes recipes_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipes
    ADD CONSTRAINT recipes_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: recipes recipes_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recipes
    ADD CONSTRAINT recipes_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: resource_user_permissions resource_user_permissions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.resource_user_permissions
    ADD CONSTRAINT resource_user_permissions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: shopping_items shopping_items_checked_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items
    ADD CONSTRAINT shopping_items_checked_by_user_id_foreign FOREIGN KEY (checked_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: shopping_items shopping_items_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items
    ADD CONSTRAINT shopping_items_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: shopping_items shopping_items_ingredient_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items
    ADD CONSTRAINT shopping_items_ingredient_id_foreign FOREIGN KEY (ingredient_id) REFERENCES public.ingredients(id) ON DELETE SET NULL;


--
-- Name: shopping_items shopping_items_shopping_list_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_items
    ADD CONSTRAINT shopping_items_shopping_list_id_foreign FOREIGN KEY (shopping_list_id) REFERENCES public.shopping_lists(id) ON DELETE CASCADE;


--
-- Name: shopping_list_events shopping_list_events_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_list_events
    ADD CONSTRAINT shopping_list_events_actor_user_id_foreign FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: shopping_list_events shopping_list_events_shopping_item_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_list_events
    ADD CONSTRAINT shopping_list_events_shopping_item_id_foreign FOREIGN KEY (shopping_item_id) REFERENCES public.shopping_items(id) ON DELETE SET NULL;


--
-- Name: shopping_list_events shopping_list_events_shopping_list_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_list_events
    ADD CONSTRAINT shopping_list_events_shopping_list_id_foreign FOREIGN KEY (shopping_list_id) REFERENCES public.shopping_lists(id) ON DELETE CASCADE;


--
-- Name: shopping_lists shopping_lists_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_lists
    ADD CONSTRAINT shopping_lists_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: shopping_lists shopping_lists_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shopping_lists
    ADD CONSTRAINT shopping_lists_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: tracker_definitions tracker_definitions_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_definitions
    ADD CONSTRAINT tracker_definitions_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tracker_definitions tracker_definitions_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_definitions
    ADD CONSTRAINT tracker_definitions_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: tracker_entries tracker_entries_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entries
    ADD CONSTRAINT tracker_entries_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: tracker_entries tracker_entries_tracker_definition_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entries
    ADD CONSTRAINT tracker_entries_tracker_definition_id_foreign FOREIGN KEY (tracker_definition_id) REFERENCES public.tracker_definitions(id) ON DELETE CASCADE;


--
-- Name: tracker_entry_values tracker_entry_values_tracker_entry_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entry_values
    ADD CONSTRAINT tracker_entry_values_tracker_entry_id_foreign FOREIGN KEY (tracker_entry_id) REFERENCES public.tracker_entries(id) ON DELETE CASCADE;


--
-- Name: tracker_entry_values tracker_entry_values_tracker_field_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_entry_values
    ADD CONSTRAINT tracker_entry_values_tracker_field_id_foreign FOREIGN KEY (tracker_field_id) REFERENCES public.tracker_fields(id) ON DELETE CASCADE;


--
-- Name: tracker_fields tracker_fields_tracker_definition_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_fields
    ADD CONSTRAINT tracker_fields_tracker_definition_id_foreign FOREIGN KEY (tracker_definition_id) REFERENCES public.tracker_definitions(id) ON DELETE CASCADE;


--
-- Name: tracker_schema_revisions tracker_schema_revisions_changed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_schema_revisions
    ADD CONSTRAINT tracker_schema_revisions_changed_by_user_id_foreign FOREIGN KEY (changed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tracker_schema_revisions tracker_schema_revisions_tracker_definition_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tracker_schema_revisions
    ADD CONSTRAINT tracker_schema_revisions_tracker_definition_id_foreign FOREIGN KEY (tracker_definition_id) REFERENCES public.tracker_definitions(id) ON DELETE CASCADE;


--
-- Name: utility_meters utility_meters_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_meters
    ADD CONSTRAINT utility_meters_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: utility_meters utility_meters_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_meters
    ADD CONSTRAINT utility_meters_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: utility_reading_revisions utility_reading_revisions_changed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_reading_revisions
    ADD CONSTRAINT utility_reading_revisions_changed_by_user_id_foreign FOREIGN KEY (changed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: utility_reading_revisions utility_reading_revisions_utility_reading_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_reading_revisions
    ADD CONSTRAINT utility_reading_revisions_utility_reading_id_foreign FOREIGN KEY (utility_reading_id) REFERENCES public.utility_readings(id) ON DELETE CASCADE;


--
-- Name: utility_readings utility_readings_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings
    ADD CONSTRAINT utility_readings_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: utility_readings utility_readings_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings
    ADD CONSTRAINT utility_readings_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: utility_readings utility_readings_utility_meter_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.utility_readings
    ADD CONSTRAINT utility_readings_utility_meter_id_foreign FOREIGN KEY (utility_meter_id) REFERENCES public.utility_meters(id) ON DELETE CASCADE;


--
-- Name: vehicle_costs vehicle_costs_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_costs
    ADD CONSTRAINT vehicle_costs_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicle_costs vehicle_costs_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_costs
    ADD CONSTRAINT vehicle_costs_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: vehicle_costs vehicle_costs_vehicle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_costs
    ADD CONSTRAINT vehicle_costs_vehicle_id_foreign FOREIGN KEY (vehicle_id) REFERENCES public.vehicles(id) ON DELETE CASCADE;


--
-- Name: vehicle_insurance_policies vehicle_insurance_policies_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_insurance_policies
    ADD CONSTRAINT vehicle_insurance_policies_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicle_insurance_policies vehicle_insurance_policies_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_insurance_policies
    ADD CONSTRAINT vehicle_insurance_policies_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: vehicle_insurance_policies vehicle_insurance_policies_vehicle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_insurance_policies
    ADD CONSTRAINT vehicle_insurance_policies_vehicle_id_foreign FOREIGN KEY (vehicle_id) REFERENCES public.vehicles(id) ON DELETE CASCADE;


--
-- Name: vehicle_maintenance_records vehicle_maintenance_records_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_maintenance_records
    ADD CONSTRAINT vehicle_maintenance_records_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicle_maintenance_records vehicle_maintenance_records_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_maintenance_records
    ADD CONSTRAINT vehicle_maintenance_records_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: vehicle_maintenance_records vehicle_maintenance_records_vehicle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_maintenance_records
    ADD CONSTRAINT vehicle_maintenance_records_vehicle_id_foreign FOREIGN KEY (vehicle_id) REFERENCES public.vehicles(id) ON DELETE CASCADE;


--
-- Name: vehicle_odometer_readings vehicle_odometer_readings_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings
    ADD CONSTRAINT vehicle_odometer_readings_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicle_odometer_readings vehicle_odometer_readings_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings
    ADD CONSTRAINT vehicle_odometer_readings_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: vehicle_odometer_readings vehicle_odometer_readings_vehicle_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_readings
    ADD CONSTRAINT vehicle_odometer_readings_vehicle_id_foreign FOREIGN KEY (vehicle_id) REFERENCES public.vehicles(id) ON DELETE CASCADE;


--
-- Name: vehicle_odometer_revisions vehicle_odometer_revisions_changed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_revisions
    ADD CONSTRAINT vehicle_odometer_revisions_changed_by_user_id_foreign FOREIGN KEY (changed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicle_odometer_revisions vehicle_odometer_revisions_vehicle_odometer_reading_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicle_odometer_revisions
    ADD CONSTRAINT vehicle_odometer_revisions_vehicle_odometer_reading_id_foreign FOREIGN KEY (vehicle_odometer_reading_id) REFERENCES public.vehicle_odometer_readings(id) ON DELETE CASCADE;


--
-- Name: vehicles vehicles_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: vehicles vehicles_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vehicles
    ADD CONSTRAINT vehicles_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--

\unrestrict A8VVGt0ZqdpxPf8PiXQ04ZsfxZjpIVgLD6wwGSw2iqjV5q4JMEeiSnD8O94HAXf

--
-- PostgreSQL database dump
--

\restrict 1TcbZzX9GKpsgt1Fhvjj9gErPyt8eOOao4sAToYnNLrmxPAguzP8wHL08vA0Dcp

-- Dumped from database version 17.12
-- Dumped by pg_dump version 17.12 (Debian 17.12-1.pgdg12+1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.migrations (id, migration, batch) FROM stdin;
1	0001_01_01_000000_create_users_table	1
2	0001_01_01_000001_create_cache_table	1
3	0001_01_01_000002_create_jobs_table	1
4	0001_01_01_000003_create_household_settings_table	1
5	0001_01_01_000004_add_normalized_email_unique_index	1
6	2026_10_19_000001_create_invitations_table	1
7	2026_10_19_000002_create_household_audit_events_table	1
8	2026_10_19_000003_create_module_states_table	1
9	2026_10_19_000004_create_module_permission_tables	1
10	2026_10_19_000005_create_tracking_tables	1
11	2026_10_20_000001_create_utility_meter_tables	1
12	2026_10_20_000002_create_vehicle_tables	1
13	2026_10_20_000003_create_finance_tables	1
14	2026_10_20_000004_create_recipe_tables	1
15	2026_10_20_000005_create_meal_plan_slots_table	1
16	2026_10_20_000006_create_pantry_tables	1
17	2026_10_20_000007_create_shopping_tables	1
18	2026_10_20_000008_create_analytics_widgets_table	1
19	2026_10_20_000009_create_import_runs_table	1
20	2026_10_20_000010_create_mcp_access_tables	1
21	2026_10_20_000011_add_ai_context_enabled_to_users_table	1
22	2026_10_20_000012_create_ai_context_entries_table	1
23	2026_10_21_000001_allow_non_expiring_mcp_tokens	1
24	2026_10_22_000001_add_ai_provider_settings_to_household_settings	1
25	2026_10_22_000002_remove_ai_module_permissions	1
26	2026_10_22_000003_add_user_locale_preferences	1
27	2026_10_23_000001_create_household_tasks_tables	1
28	2026_10_24_000001_add_recurrence_anchor_date_to_household_tasks	1
29	2026_10_24_000001_add_reminder_preferences_and_records	1
30	2026_10_24_000001_create_finance_import_runs_table	1
31	2026_10_24_000002_create_finance_imported_transactions_table	1
32	2026_10_24_000003_add_payee_to_financial_transactions_table	1
33	2026_10_24_000003_make_correction_reasons_optional	1
34	2026_10_26_000001_add_ip_allowlist_to_household_settings	1
35	2026_10_29_000001_create_receipt_documents_table	1
36	2026_10_29_000002_add_fuel_details_to_vehicle_costs	1
37	2026_10_29_160000_create_notes_module_tables	1
38	2026_10_29_161000_create_household_task_checklist_tables	1
39	2026_11_02_000001_remove_pantry_module	1
40	2026_11_06_000001_add_source_references_to_food_records	1
41	2026_11_06_000001_restore_pantry_module_tables	1
42	2026_11_08_000001_add_full_tank_markers_to_fuel_records	1
43	2026_11_08_000001_allow_incomplete_recipe_imports	1
44	2026_11_10_000001_add_tracker_entry_attachments	1
45	2026_11_10_000001_add_vehicle_cost_invoices	1
46	2026_11_23_000001_add_recipe_units_to_users_table	1
47	2026_11_23_000002_add_pantry_received_marker_to_shopping_items	1
48	2026_11_23_000003_add_analytics_chart_columns	1
49	2026_11_23_000004_remove_finance_and_import_module_access	1
50	2026_11_30_000001_create_ingredient_catalog	1
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 50, true);


--
-- PostgreSQL database dump complete
--

\unrestrict 1TcbZzX9GKpsgt1Fhvjj9gErPyt8eOOao4sAToYnNLrmxPAguzP8wHL08vA0Dcp

