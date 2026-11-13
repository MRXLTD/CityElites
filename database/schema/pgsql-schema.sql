--
-- PostgreSQL database dump
--

-- Dumped from database version 10.23
-- Dumped by pg_dump version 10.23

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: plpgsql; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS plpgsql WITH SCHEMA pg_catalog;


--
-- Name: EXTENSION plpgsql; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION plpgsql IS 'PL/pgSQL procedural language';


SET default_tablespace = '';

SET default_with_oids = false;

--
-- Name: app_notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_notifications (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    body text,
    url character varying(255),
    image_url character varying(255),
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: app_notifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.app_notifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: app_notifications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.app_notifications_id_seq OWNED BY public.app_notifications.id;


--
-- Name: applications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.applications (
    id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    offer_id bigint NOT NULL,
    message text,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    initiated_by character varying(20) DEFAULT 'influencer'::character varying NOT NULL,
    offer_location_id bigint,
    proposed_visit_date date
);


--
-- Name: applications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.applications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: applications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.applications_id_seq OWNED BY public.applications.id;


--
-- Name: audience_segments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audience_segments (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    min_age smallint NOT NULL,
    max_age smallint NOT NULL,
    sort_order smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: audience_segments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audience_segments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audience_segments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audience_segments_id_seq OWNED BY public.audience_segments.id;


--
-- Name: brand_locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brand_locations (
    id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    formatted_address character varying(255) NOT NULL,
    address_line1 character varying(255),
    city character varying(255),
    admin_area character varying(255),
    country character varying(255),
    country_code character varying(2),
    postal_code character varying(255),
    latitude numeric(10,7) NOT NULL,
    longitude numeric(10,7) NOT NULL,
    provider character varying(255) DEFAULT 'locationiq'::character varying NOT NULL,
    external_id character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: brand_locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brand_locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brand_locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brand_locations_id_seq OWNED BY public.brand_locations.id;


--
-- Name: brand_profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brand_profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    business_name character varying(255) NOT NULL,
    profile_completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    profile_image character varying(255),
    contact_name character varying(255),
    contact_phone character varying(255)
);


--
-- Name: brand_profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brand_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brand_profiles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brand_profiles_id_seq OWNED BY public.brand_profiles.id;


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
-- Name: campaign_niches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaign_niches (
    id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    content_niche_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: campaign_niches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.campaign_niches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: campaign_niches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.campaign_niches_id_seq OWNED BY public.campaign_niches.id;


--
-- Name: campaigns; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.campaigns (
    id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    feature_image character varying(255),
    is_featured boolean DEFAULT false NOT NULL,
    starts_at date,
    ends_at date,
    capacity_mode character varying(255) NOT NULL,
    total_slots integer,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: campaigns_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.campaigns_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: campaigns_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.campaigns_id_seq OWNED BY public.campaigns.id;


--
-- Name: content_niches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.content_niches (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    sort_order smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: content_niches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.content_niches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: content_niches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.content_niches_id_seq OWNED BY public.content_niches.id;


--
-- Name: conversations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.conversations (
    id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    application_id bigint
);


--
-- Name: conversations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.conversations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: conversations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.conversations_id_seq OWNED BY public.conversations.id;


--
-- Name: email_change_otps; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.email_change_otps (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    code_hash character varying(255) NOT NULL,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    last_sent_at timestamp(0) without time zone,
    verified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: email_change_otps_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.email_change_otps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: email_change_otps_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.email_change_otps_id_seq OWNED BY public.email_change_otps.id;


--
-- Name: email_verification_otps; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.email_verification_otps (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    code_hash character varying(255) NOT NULL,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    last_sent_at timestamp(0) without time zone,
    verified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: email_verification_otps_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.email_verification_otps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: email_verification_otps_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.email_verification_otps_id_seq OWNED BY public.email_verification_otps.id;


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
-- Name: influencer_audience_segments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.influencer_audience_segments (
    id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    audience_segment_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: influencer_audience_segments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.influencer_audience_segments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: influencer_audience_segments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.influencer_audience_segments_id_seq OWNED BY public.influencer_audience_segments.id;


--
-- Name: influencer_content_niches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.influencer_content_niches (
    id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    content_niche_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: influencer_content_niches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.influencer_content_niches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: influencer_content_niches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.influencer_content_niches_id_seq OWNED BY public.influencer_content_niches.id;


--
-- Name: influencer_locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.influencer_locations (
    id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    location_id bigint NOT NULL,
    sort_order smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: influencer_locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.influencer_locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: influencer_locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.influencer_locations_id_seq OWNED BY public.influencer_locations.id;


--
-- Name: influencer_profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.influencer_profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    known_as character varying(255),
    phone character varying(32),
    profile_completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    bio text,
    profile_image character varying(255)
);


--
-- Name: influencer_profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.influencer_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: influencer_profiles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.influencer_profiles_id_seq OWNED BY public.influencer_profiles.id;


--
-- Name: influencer_social_accounts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.influencer_social_accounts (
    id bigint NOT NULL,
    influencer_profile_id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    username character varying(255) NOT NULL,
    following_count integer NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: influencer_social_accounts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.influencer_social_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: influencer_social_accounts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.influencer_social_accounts_id_seq OWNED BY public.influencer_social_accounts.id;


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
-- Name: locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.locations (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    country character varying(255) NOT NULL,
    country_code character(2) NOT NULL,
    admin_area character varying(255),
    latitude numeric(10,7),
    longitude numeric(10,7),
    provider character varying(255),
    external_id character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    population bigint
);


--
-- Name: locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.locations_id_seq OWNED BY public.locations.id;


--
-- Name: messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.messages (
    id bigint NOT NULL,
    conversation_id bigint NOT NULL,
    sender_user_id bigint NOT NULL,
    body text,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    attachment_type character varying(255),
    attachment_path character varying(255),
    attachment_name character varying(255),
    attachment_size bigint,
    attachment_lat numeric(10,7),
    attachment_lng numeric(10,7),
    event_type character varying(255),
    event_title character varying(255),
    event_subtitle character varying(255),
    edited_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    event_note text,
    visit_id bigint
);


--
-- Name: messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.messages_id_seq OWNED BY public.messages.id;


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
-- Name: offer_locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.offer_locations (
    id bigint NOT NULL,
    offer_id bigint NOT NULL,
    brand_location_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: offer_locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.offer_locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: offer_locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.offer_locations_id_seq OWNED BY public.offer_locations.id;


--
-- Name: offer_platforms; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.offer_platforms (
    id bigint NOT NULL,
    offer_id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: offer_platforms_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.offer_platforms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: offer_platforms_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.offer_platforms_id_seq OWNED BY public.offer_platforms.id;


--
-- Name: offers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.offers (
    id bigint NOT NULL,
    campaign_id bigint NOT NULL,
    slots integer,
    visit_window_start date,
    visit_window_end date,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    guests_allowed integer DEFAULT 0 NOT NULL,
    collaboration_type character varying(20),
    brand_brief text,
    payment_type character varying(20),
    cash_amount numeric(10,2),
    cash_description text,
    comped_description text,
    min_followers integer,
    allow_ineligible_to_apply boolean DEFAULT false NOT NULL,
    feature_image character varying(255),
    location_mode character varying(20) DEFAULT 'all'::character varying NOT NULL,
    name character varying(255)
);


--
-- Name: offers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.offers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: offers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.offers_id_seq OWNED BY public.offers.id;


--
-- Name: passkeys; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.passkeys (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    credential_id character varying(255) NOT NULL,
    credential json NOT NULL,
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: passkeys_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.passkeys_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: passkeys_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.passkeys_id_seq OWNED BY public.passkeys.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: push_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.push_subscriptions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    endpoint text NOT NULL,
    public_key character varying(255) NOT NULL,
    auth_token character varying(255) NOT NULL,
    content_encoding character varying(255) DEFAULT 'aes128gcm'::character varying NOT NULL,
    user_agent character varying(500),
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: push_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.push_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: push_subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.push_subscriptions_id_seq OWNED BY public.push_subscriptions.id;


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
    two_factor_secret text,
    two_factor_recovery_codes text,
    two_factor_confirmed_at timestamp(0) without time zone,
    account_type character varying(20) DEFAULT 'influencer'::character varying NOT NULL,
    account_status smallint DEFAULT '0'::smallint NOT NULL,
    account_level smallint DEFAULT '0'::smallint NOT NULL,
    theme_mode character varying(10) DEFAULT 'auto'::character varying NOT NULL,
    accent_color character varying(20) DEFAULT 'blue'::character varying NOT NULL,
    username character varying(255) NOT NULL,
    pending_email character varying(255),
    suspended_at timestamp(0) without time zone,
    username_selected_at timestamp(0) without time zone,
    notification_sound_enabled boolean DEFAULT true NOT NULL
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
-- Name: visits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.visits (
    id bigint NOT NULL,
    application_id bigint NOT NULL,
    status character varying(20) DEFAULT 'proposed'::character varying NOT NULL,
    proposed_date date,
    proposed_by_user_id bigint,
    proposed_at timestamp(0) without time zone,
    scheduled_date date,
    scheduled_at timestamp(0) without time zone,
    qr_token character varying(64),
    pin_code character varying(4),
    code_expires_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    completed_by_user_id bigint,
    brand_rated_influencer boolean,
    brand_rated_influencer_at timestamp(0) without time zone,
    influencer_rated_brand boolean,
    influencer_rated_brand_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    reminder_sent_at timestamp(0) without time zone,
    ready_notified_at timestamp(0) without time zone,
    content_status character varying(20),
    content_url character varying(255),
    content_note text,
    content_submitted_at timestamp(0) without time zone,
    content_reviewed_at timestamp(0) without time zone,
    content_reviewed_by_user_id bigint,
    content_review_note text,
    previous_scheduled_date date
);


--
-- Name: visits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.visits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: visits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.visits_id_seq OWNED BY public.visits.id;


--
-- Name: app_notifications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_notifications ALTER COLUMN id SET DEFAULT nextval('public.app_notifications_id_seq'::regclass);


--
-- Name: applications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications ALTER COLUMN id SET DEFAULT nextval('public.applications_id_seq'::regclass);


--
-- Name: audience_segments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audience_segments ALTER COLUMN id SET DEFAULT nextval('public.audience_segments_id_seq'::regclass);


--
-- Name: brand_locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_locations ALTER COLUMN id SET DEFAULT nextval('public.brand_locations_id_seq'::regclass);


--
-- Name: brand_profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles ALTER COLUMN id SET DEFAULT nextval('public.brand_profiles_id_seq'::regclass);


--
-- Name: campaign_niches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches ALTER COLUMN id SET DEFAULT nextval('public.campaign_niches_id_seq'::regclass);


--
-- Name: campaigns id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns ALTER COLUMN id SET DEFAULT nextval('public.campaigns_id_seq'::regclass);


--
-- Name: content_niches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.content_niches ALTER COLUMN id SET DEFAULT nextval('public.content_niches_id_seq'::regclass);


--
-- Name: conversations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations ALTER COLUMN id SET DEFAULT nextval('public.conversations_id_seq'::regclass);


--
-- Name: email_change_otps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_change_otps ALTER COLUMN id SET DEFAULT nextval('public.email_change_otps_id_seq'::regclass);


--
-- Name: email_verification_otps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verification_otps ALTER COLUMN id SET DEFAULT nextval('public.email_verification_otps_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: influencer_audience_segments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_audience_segments ALTER COLUMN id SET DEFAULT nextval('public.influencer_audience_segments_id_seq'::regclass);


--
-- Name: influencer_content_niches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_content_niches ALTER COLUMN id SET DEFAULT nextval('public.influencer_content_niches_id_seq'::regclass);


--
-- Name: influencer_locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations ALTER COLUMN id SET DEFAULT nextval('public.influencer_locations_id_seq'::regclass);


--
-- Name: influencer_profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_profiles ALTER COLUMN id SET DEFAULT nextval('public.influencer_profiles_id_seq'::regclass);


--
-- Name: influencer_social_accounts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_social_accounts ALTER COLUMN id SET DEFAULT nextval('public.influencer_social_accounts_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations ALTER COLUMN id SET DEFAULT nextval('public.locations_id_seq'::regclass);


--
-- Name: messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages ALTER COLUMN id SET DEFAULT nextval('public.messages_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: offer_locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_locations ALTER COLUMN id SET DEFAULT nextval('public.offer_locations_id_seq'::regclass);


--
-- Name: offer_platforms id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_platforms ALTER COLUMN id SET DEFAULT nextval('public.offer_platforms_id_seq'::regclass);


--
-- Name: offers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offers ALTER COLUMN id SET DEFAULT nextval('public.offers_id_seq'::regclass);


--
-- Name: passkeys id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.passkeys ALTER COLUMN id SET DEFAULT nextval('public.passkeys_id_seq'::regclass);


--
-- Name: push_subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.push_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.push_subscriptions_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: visits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits ALTER COLUMN id SET DEFAULT nextval('public.visits_id_seq'::regclass);


--
-- Name: app_notifications app_notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_notifications
    ADD CONSTRAINT app_notifications_pkey PRIMARY KEY (id);


--
-- Name: applications applications_influencer_profile_id_campaign_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_influencer_profile_id_campaign_id_unique UNIQUE (influencer_profile_id, campaign_id);


--
-- Name: applications applications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_pkey PRIMARY KEY (id);


--
-- Name: audience_segments audience_segments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audience_segments
    ADD CONSTRAINT audience_segments_pkey PRIMARY KEY (id);


--
-- Name: brand_locations brand_locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_locations
    ADD CONSTRAINT brand_locations_pkey PRIMARY KEY (id);


--
-- Name: brand_profiles brand_profiles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles
    ADD CONSTRAINT brand_profiles_pkey PRIMARY KEY (id);


--
-- Name: brand_profiles brand_profiles_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles
    ADD CONSTRAINT brand_profiles_user_id_unique UNIQUE (user_id);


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
-- Name: campaign_niches campaign_niches_campaign_id_content_niche_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches
    ADD CONSTRAINT campaign_niches_campaign_id_content_niche_id_unique UNIQUE (campaign_id, content_niche_id);


--
-- Name: campaign_niches campaign_niches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches
    ADD CONSTRAINT campaign_niches_pkey PRIMARY KEY (id);


--
-- Name: campaigns campaigns_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns
    ADD CONSTRAINT campaigns_pkey PRIMARY KEY (id);


--
-- Name: content_niches content_niches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.content_niches
    ADD CONSTRAINT content_niches_pkey PRIMARY KEY (id);


--
-- Name: content_niches content_niches_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.content_niches
    ADD CONSTRAINT content_niches_slug_unique UNIQUE (slug);


--
-- Name: conversations conversations_application_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_application_id_unique UNIQUE (application_id);


--
-- Name: conversations conversations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_pkey PRIMARY KEY (id);


--
-- Name: email_change_otps email_change_otps_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_change_otps
    ADD CONSTRAINT email_change_otps_pkey PRIMARY KEY (id);


--
-- Name: email_verification_otps email_verification_otps_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verification_otps
    ADD CONSTRAINT email_verification_otps_pkey PRIMARY KEY (id);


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
-- Name: influencer_audience_segments influencer_audience_segments_influencer_profile_id_audience_seg; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_audience_segments
    ADD CONSTRAINT influencer_audience_segments_influencer_profile_id_audience_seg UNIQUE (influencer_profile_id, audience_segment_id);


--
-- Name: influencer_audience_segments influencer_audience_segments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_audience_segments
    ADD CONSTRAINT influencer_audience_segments_pkey PRIMARY KEY (id);


--
-- Name: influencer_content_niches influencer_content_niches_influencer_profile_id_content_niche_i; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_content_niches
    ADD CONSTRAINT influencer_content_niches_influencer_profile_id_content_niche_i UNIQUE (influencer_profile_id, content_niche_id);


--
-- Name: influencer_content_niches influencer_content_niches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_content_niches
    ADD CONSTRAINT influencer_content_niches_pkey PRIMARY KEY (id);


--
-- Name: influencer_locations influencer_locations_influencer_profile_id_location_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations
    ADD CONSTRAINT influencer_locations_influencer_profile_id_location_id_unique UNIQUE (influencer_profile_id, location_id);


--
-- Name: influencer_locations influencer_locations_influencer_profile_id_sort_order_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations
    ADD CONSTRAINT influencer_locations_influencer_profile_id_sort_order_unique UNIQUE (influencer_profile_id, sort_order);


--
-- Name: influencer_locations influencer_locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations
    ADD CONSTRAINT influencer_locations_pkey PRIMARY KEY (id);


--
-- Name: influencer_profiles influencer_profiles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_profiles
    ADD CONSTRAINT influencer_profiles_pkey PRIMARY KEY (id);


--
-- Name: influencer_profiles influencer_profiles_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_profiles
    ADD CONSTRAINT influencer_profiles_user_id_unique UNIQUE (user_id);


--
-- Name: influencer_social_accounts influencer_social_accounts_influencer_profile_id_platform_uniqu; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_social_accounts
    ADD CONSTRAINT influencer_social_accounts_influencer_profile_id_platform_uniqu UNIQUE (influencer_profile_id, platform);


--
-- Name: influencer_social_accounts influencer_social_accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_social_accounts
    ADD CONSTRAINT influencer_social_accounts_pkey PRIMARY KEY (id);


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
-- Name: locations locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_pkey PRIMARY KEY (id);


--
-- Name: locations locations_provider_external_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_provider_external_id_unique UNIQUE (provider, external_id);


--
-- Name: messages messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: offer_locations offer_locations_offer_id_brand_location_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_locations
    ADD CONSTRAINT offer_locations_offer_id_brand_location_id_unique UNIQUE (offer_id, brand_location_id);


--
-- Name: offer_locations offer_locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_locations
    ADD CONSTRAINT offer_locations_pkey PRIMARY KEY (id);


--
-- Name: offer_platforms offer_platforms_offer_id_platform_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_platforms
    ADD CONSTRAINT offer_platforms_offer_id_platform_unique UNIQUE (offer_id, platform);


--
-- Name: offer_platforms offer_platforms_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_platforms
    ADD CONSTRAINT offer_platforms_pkey PRIMARY KEY (id);


--
-- Name: offers offers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offers
    ADD CONSTRAINT offers_pkey PRIMARY KEY (id);


--
-- Name: passkeys passkeys_credential_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.passkeys
    ADD CONSTRAINT passkeys_credential_id_unique UNIQUE (credential_id);


--
-- Name: passkeys passkeys_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.passkeys
    ADD CONSTRAINT passkeys_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: push_subscriptions push_subscriptions_endpoint_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.push_subscriptions
    ADD CONSTRAINT push_subscriptions_endpoint_unique UNIQUE (endpoint);


--
-- Name: push_subscriptions push_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.push_subscriptions
    ADD CONSTRAINT push_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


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
-- Name: users users_username_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_username_unique UNIQUE (username);


--
-- Name: visits visits_application_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_application_id_unique UNIQUE (application_id);


--
-- Name: visits visits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_pkey PRIMARY KEY (id);


--
-- Name: app_notifications_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_notifications_user_id_created_at_index ON public.app_notifications USING btree (user_id, created_at);


--
-- Name: audience_segments_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audience_segments_sort_order_index ON public.audience_segments USING btree (sort_order);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: content_niches_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX content_niches_sort_order_index ON public.content_niches USING btree (sort_order);


--
-- Name: email_change_otps_user_id_verified_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX email_change_otps_user_id_verified_at_index ON public.email_change_otps USING btree (user_id, verified_at);


--
-- Name: email_verification_otps_user_id_verified_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX email_verification_otps_user_id_verified_at_index ON public.email_verification_otps USING btree (user_id, verified_at);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: influencer_social_accounts_platform_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX influencer_social_accounts_platform_index ON public.influencer_social_accounts USING btree (platform);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: locations_country_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX locations_country_code_index ON public.locations USING btree (country_code);


--
-- Name: locations_name_country_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX locations_name_country_index ON public.locations USING btree (name, country);


--
-- Name: passkeys_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX passkeys_user_id_index ON public.passkeys USING btree (user_id);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: app_notifications app_notifications_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_notifications
    ADD CONSTRAINT app_notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: applications applications_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE CASCADE;


--
-- Name: applications applications_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: applications applications_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


--
-- Name: applications applications_offer_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.applications
    ADD CONSTRAINT applications_offer_location_id_foreign FOREIGN KEY (offer_location_id) REFERENCES public.brand_locations(id) ON DELETE SET NULL;


--
-- Name: brand_locations brand_locations_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_locations
    ADD CONSTRAINT brand_locations_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: brand_profiles brand_profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles
    ADD CONSTRAINT brand_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: campaign_niches campaign_niches_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches
    ADD CONSTRAINT campaign_niches_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE CASCADE;


--
-- Name: campaign_niches campaign_niches_content_niche_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches
    ADD CONSTRAINT campaign_niches_content_niche_id_foreign FOREIGN KEY (content_niche_id) REFERENCES public.content_niches(id) ON DELETE CASCADE;


--
-- Name: campaigns campaigns_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns
    ADD CONSTRAINT campaigns_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: conversations conversations_application_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_application_id_foreign FOREIGN KEY (application_id) REFERENCES public.applications(id) ON DELETE SET NULL;


--
-- Name: conversations conversations_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: conversations conversations_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: email_change_otps email_change_otps_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_change_otps
    ADD CONSTRAINT email_change_otps_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: email_verification_otps email_verification_otps_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verification_otps
    ADD CONSTRAINT email_verification_otps_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: influencer_audience_segments influencer_audience_segments_audience_segment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_audience_segments
    ADD CONSTRAINT influencer_audience_segments_audience_segment_id_foreign FOREIGN KEY (audience_segment_id) REFERENCES public.audience_segments(id) ON DELETE CASCADE;


--
-- Name: influencer_audience_segments influencer_audience_segments_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_audience_segments
    ADD CONSTRAINT influencer_audience_segments_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: influencer_content_niches influencer_content_niches_content_niche_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_content_niches
    ADD CONSTRAINT influencer_content_niches_content_niche_id_foreign FOREIGN KEY (content_niche_id) REFERENCES public.content_niches(id) ON DELETE CASCADE;


--
-- Name: influencer_content_niches influencer_content_niches_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_content_niches
    ADD CONSTRAINT influencer_content_niches_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: influencer_locations influencer_locations_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations
    ADD CONSTRAINT influencer_locations_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: influencer_locations influencer_locations_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_locations
    ADD CONSTRAINT influencer_locations_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE CASCADE;


--
-- Name: influencer_profiles influencer_profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_profiles
    ADD CONSTRAINT influencer_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: influencer_social_accounts influencer_social_accounts_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_social_accounts
    ADD CONSTRAINT influencer_social_accounts_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: messages messages_conversation_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES public.conversations(id) ON DELETE CASCADE;


--
-- Name: messages messages_sender_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_sender_user_id_foreign FOREIGN KEY (sender_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: messages messages_visit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_visit_id_foreign FOREIGN KEY (visit_id) REFERENCES public.visits(id) ON DELETE SET NULL;


--
-- Name: offer_locations offer_locations_brand_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_locations
    ADD CONSTRAINT offer_locations_brand_location_id_foreign FOREIGN KEY (brand_location_id) REFERENCES public.brand_locations(id) ON DELETE CASCADE;


--
-- Name: offer_locations offer_locations_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_locations
    ADD CONSTRAINT offer_locations_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


--
-- Name: offer_platforms offer_platforms_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_platforms
    ADD CONSTRAINT offer_platforms_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


--
-- Name: offers offers_campaign_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offers
    ADD CONSTRAINT offers_campaign_id_foreign FOREIGN KEY (campaign_id) REFERENCES public.campaigns(id) ON DELETE CASCADE;


--
-- Name: passkeys passkeys_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.passkeys
    ADD CONSTRAINT passkeys_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: push_subscriptions push_subscriptions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.push_subscriptions
    ADD CONSTRAINT push_subscriptions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: visits visits_application_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_application_id_foreign FOREIGN KEY (application_id) REFERENCES public.applications(id) ON DELETE CASCADE;


--
-- Name: visits visits_completed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_completed_by_user_id_foreign FOREIGN KEY (completed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: visits visits_content_reviewed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_content_reviewed_by_user_id_foreign FOREIGN KEY (content_reviewed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: visits visits_proposed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits
    ADD CONSTRAINT visits_proposed_by_user_id_foreign FOREIGN KEY (proposed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- PostgreSQL database dump complete
--

--
-- PostgreSQL database dump
--

-- Dumped from database version 10.23
-- Dumped by pg_dump version 10.23

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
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
4	2026_08_12_101115_add_two_factor_columns_to_users_table	2
5	2026_08_12_101116_create_passkeys_table	2
6	2026_08_12_180000_add_account_type_to_users_table	3
7	2026_08_12_180100_create_email_verification_otps_table	4
8	2026_08_13_082429_add_account_status_to_users_table	5
9	2026_08_13_110000_create_influencer_profiles_table	5
10	2026_08_13_082853_add_account_level_to_users_table	6
11	2026_08_13_092921_create_locations_table	7
12	2026_08_13_093238_create_influencer_locations_table	8
13	2026_08_13_093437_create_influencer_social_accounts_table	9
14	2026_08_13_093645_create_content_niches_table	10
15	2026_08_13_093711_create_influencer_content_niches_table	10
16	2026_08_13_093739_create_audience_segments_table	10
17	2026_08_13_093755_create_influencer_audience_segments_table	10
18	2026_08_14_073717_add_population_and_unique_provider_index_to_locations_table	11
19	2026_08_14_090000_add_theme_preferences_to_users_table	12
20	2026_08_14_120000_drop_surname_from_influencer_profiles_table	13
21	2026_08_14_120100_create_brand_profiles_table	13
22	2026_08_14_120200_create_brand_locations_table	13
23	2026_08_14_130000_create_campaigns_table	14
24	2026_08_14_130100_create_offers_table	14
25	2026_08_14_130200_create_offer_niches_table	14
26	2026_08_14_130300_create_offer_platforms_table	14
27	2026_08_14_140000_add_guests_allowed_to_offers_table	15
28	2026_08_14_150000_add_shared_fields_to_campaigns_table	16
29	2026_08_14_150100_create_campaign_niches_table	16
30	2026_08_14_150200_create_campaign_platforms_table	16
31	2026_08_14_150300_remove_shared_fields_from_offers_table	16
32	2026_08_14_150400_drop_offer_niches_and_offer_platforms_tables	16
33	2026_08_15_001519_add_cash_description_to_campaigns_table	17
34	2026_08_18_000000_create_applications_table	18
35	2026_08_19_000000_add_offer_specific_fields_to_offers_table	19
36	2026_08_19_000100_create_offer_platforms_table	19
37	2026_08_19_000200_backfill_offer_fields_from_campaigns	19
38	2026_08_19_000300_remove_offer_fields_from_campaigns_table	19
39	2026_08_19_000400_drop_campaign_platforms_table	19
40	2026_08_19_000500_drop_application_deadline_from_offers_table	20
41	2026_08_19_001000_add_bio_to_influencer_profiles_table	21
42	2026_08_19_001100_add_brand_recommendation_fields_to_applications_table	21
43	2026_08_19_001200_create_conversations_table	21
44	2026_08_19_001300_create_messages_table	21
45	2026_08_19_002000_add_username_to_users_table	22
46	2026_08_19_003000_add_attachments_to_messages_table	23
47	2026_08_19_004000_add_events_and_edit_state_to_messages_table	24
48	2026_08_19_124844_add_profile_image_to_brand_profiles_table	25
49	2026_08_19_124845_add_location_mode_to_offers_table	25
50	2026_08_19_124846_create_offer_locations_table	25
51	2026_08_19_124847_add_offer_location_id_to_applications_table	25
52	2026_08_19_134721_add_pending_email_to_users_table	26
53	2026_08_19_134722_create_email_change_otps_table	26
54	2026_08_19_142932_add_contact_details_to_brand_profiles_table	27
55	2026_08_19_143109_add_profile_image_to_influencer_profiles_table	28
56	2026_08_19_143343_make_phone_nullable_on_influencer_profiles_table	29
57	2026_08_19_163431_add_event_note_to_messages_table	30
58	2026_08_19_171656_add_suspended_at_to_users_table	31
59	2026_08_19_190000_create_visits_table	32
60	2026_08_19_190100_drop_recommended_from_applications_table	33
61	2026_08_19_190200_add_visit_id_to_messages_table	34
62	2026_08_20_090000_add_username_selected_at_to_users_table	35
63	2026_08_20_090500_add_name_to_offers_table	36
64	2026_08_20_100000_restructure_conversations_for_applications	37
65	2026_08_20_090001_backfill_username_selected_at_for_onboarded_users	38
66	2026_08_20_110000_add_proposed_visit_date_to_applications_table	39
67	2026_08_20_120000_move_brand_names_into_contact_name	40
68	2026_08_20_130000_create_app_notifications_table	41
69	2026_08_20_130100_add_notification_preferences_to_users_table	41
70	2026_08_20_140000_drop_notifications_enabled_from_users_table	42
71	2026_08_20_150000_add_reminder_columns_to_visits_table	43
73	2026_08_20_160000_add_content_approval_columns_to_visits_table	44
74	2026_08_25_093731_add_previous_scheduled_date_to_visits_table	45
75	2026_11_13_120000_create_push_subscriptions_table	46
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 75, true);


--
-- PostgreSQL database dump complete
--

