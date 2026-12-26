--
-- PostgreSQL database dump
--


-- Dumped from database version 16.16
-- Dumped by pg_dump version 16.16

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

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: admin_actions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.admin_actions (
    id bigint NOT NULL,
    admin_user_id bigint,
    admin_name character varying(255) NOT NULL,
    action character varying(80) NOT NULL,
    subject_code character varying(20),
    subject_label character varying(255),
    details jsonb,
    ip character varying(45),
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: admin_actions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.admin_actions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: admin_actions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.admin_actions_id_seq OWNED BY public.admin_actions.id;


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
    updated_at timestamp(0) without time zone,
    subject_user_id bigint,
    subject_name character varying(255),
    brand_profile_id bigint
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
-- Name: blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.blocks (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    blocked_user_id bigint NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: blocks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.blocks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: blocks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.blocks_id_seq OWNED BY public.blocks.id;


--
-- Name: brand_levels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brand_levels (
    id bigint NOT NULL,
    key character varying(40) NOT NULL,
    name character varying(40) NOT NULL,
    min_rated smallint DEFAULT '0'::smallint NOT NULL,
    min_score smallint DEFAULT '0'::smallint NOT NULL,
    min_partners smallint DEFAULT '0'::smallint NOT NULL,
    no_cancel_months smallint,
    active_months smallint,
    "position" smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: brand_levels_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brand_levels_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brand_levels_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brand_levels_id_seq OWNED BY public.brand_levels.id;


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
    updated_at timestamp(0) without time zone,
    timezone character varying(64)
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
    contact_phone character varying(255),
    status_override character varying(40),
    status_override_at timestamp(0) without time zone,
    status_override_by bigint,
    approved_at timestamp(0) without time zone,
    declined_at timestamp(0) without time zone,
    decline_reason character varying(255)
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
-- Name: brand_team; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brand_team (
    id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    user_id bigint NOT NULL,
    main boolean DEFAULT false NOT NULL,
    role character varying(20) DEFAULT 'full'::character varying NOT NULL,
    all_locations boolean DEFAULT true NOT NULL,
    added_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: brand_team_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brand_team_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brand_team_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brand_team_id_seq OWNED BY public.brand_team.id;


--
-- Name: brand_team_locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brand_team_locations (
    team_member_id bigint NOT NULL,
    brand_location_id bigint NOT NULL
);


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
-- Name: cancelled_cards; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cancelled_cards (
    id bigint NOT NULL,
    card_number character varying(16),
    code character varying(8),
    account_type character varying(20) NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    username character varying(255),
    status character varying(20),
    how character varying(20) NOT NULL,
    reason text,
    joined_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: cancelled_cards_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cancelled_cards_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cancelled_cards_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cancelled_cards_id_seq OWNED BY public.cancelled_cards.id;


--
-- Name: collab_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.collab_messages (
    id bigint NOT NULL,
    collaboration_id bigint NOT NULL,
    sender_user_id bigint NOT NULL,
    body text,
    attachment_path character varying(255),
    attachment_mime character varying(60),
    edited_at timestamp(0) without time zone,
    deleted_at timestamp(0) without time zone,
    removed_by_admin_at timestamp(0) without time zone,
    created_at timestamp(6) without time zone,
    updated_at timestamp(6) without time zone,
    attachment_lat numeric(10,7),
    attachment_lng numeric(10,7),
    attachment_name character varying(255),
    author_user_id bigint
);


--
-- Name: collab_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.collab_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: collab_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.collab_messages_id_seq OWNED BY public.collab_messages.id;


--
-- Name: collab_reads; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.collab_reads (
    id bigint NOT NULL,
    collaboration_id bigint NOT NULL,
    user_id bigint NOT NULL,
    last_read_message_id bigint DEFAULT '0'::bigint NOT NULL,
    updated_at timestamp(0) without time zone,
    emailed_message_id bigint
);


--
-- Name: collab_reads_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.collab_reads_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: collab_reads_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.collab_reads_id_seq OWNED BY public.collab_reads.id;


--
-- Name: collaboration_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.collaboration_events (
    id bigint NOT NULL,
    collaboration_id bigint NOT NULL,
    type character varying(40) NOT NULL,
    actor_user_id bigint,
    from_status character varying(20),
    to_status character varying(20),
    payload jsonb,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    person_name character varying(120)
);


--
-- Name: collaboration_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.collaboration_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: collaboration_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.collaboration_events_id_seq OWNED BY public.collaboration_events.id;


--
-- Name: collaborations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.collaborations (
    id bigint NOT NULL,
    offer_id bigint NOT NULL,
    offer_slot_id bigint,
    influencer_profile_id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    brand_location_id bigint,
    status character varying(20) DEFAULT 'requested'::character varying NOT NULL,
    initiated_by character varying(20) DEFAULT 'influencer'::character varying NOT NULL,
    party_size smallint DEFAULT '1'::smallint NOT NULL,
    intro_note text,
    confirmed_at timestamp(0) without time zone,
    checked_in_at timestamp(0) without time zone,
    delivered_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    cancelled_by character varying(20),
    cancel_reason character varying(255),
    delivery_url character varying(500),
    delivery_note text,
    pass_token character varying(64),
    pass_pin character varying(4),
    pass_expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    brand_rates_creator boolean,
    brand_rated_at timestamp(0) without time zone,
    creator_rates_brand boolean,
    creator_rated_at timestamp(0) without time zone,
    proposed_slot_id bigint,
    reschedule_by_user_id bigint,
    reschedule_at timestamp(0) without time zone,
    code character varying(5) NOT NULL,
    changes_note text,
    changes_requested_at timestamp(0) without time zone,
    delivery_rounds smallint DEFAULT '0'::smallint NOT NULL,
    reminder_sent_at timestamp(0) without time zone,
    day_of_notified_at timestamp(0) without time zone,
    conversation_opened_at timestamp(0) without time zone,
    terms jsonb,
    terms_proposed jsonb,
    terms_proposed_at timestamp(0) without time zone,
    answer_by timestamp(0) without time zone,
    answer_reminders smallint DEFAULT '0'::smallint NOT NULL,
    deliver_by timestamp(0) without time zone,
    deliver_reminded_at timestamp(0) without time zone,
    deliver_overdue_at timestamp(0) without time zone,
    arrival_asked_at timestamp(0) without time zone,
    arrival_asked_creator_at timestamp(0) without time zone,
    no_show_at timestamp(0) without time zone,
    objected_at timestamp(0) without time zone,
    objection_note text,
    brand_stars smallint,
    creator_stars smallint,
    brand_comment text,
    creator_comment text,
    rating_closes_at timestamp(0) without time zone,
    ratings_closed_at timestamp(0) without time zone,
    late_cancel boolean DEFAULT false NOT NULL,
    ad_labelled_at timestamp(0) without time zone
);


--
-- Name: collaborations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.collaborations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: collaborations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.collaborations_id_seq OWNED BY public.collaborations.id;


--
-- Name: contact_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.contact_messages (
    id bigint NOT NULL,
    name character varying(120) NOT NULL,
    email character varying(255) NOT NULL,
    topic character varying(20) NOT NULL,
    company character varying(160),
    message text NOT NULL,
    user_id bigint,
    ip character varying(45),
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    reply text,
    replied_at timestamp(0) without time zone,
    replied_by bigint
);


--
-- Name: contact_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.contact_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: contact_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.contact_messages_id_seq OWNED BY public.contact_messages.id;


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
-- Name: devices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.devices (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    personal_access_token_id bigint,
    platform character varying(10) DEFAULT 'ios'::character varying NOT NULL,
    token character varying(200) NOT NULL,
    sandbox boolean DEFAULT false NOT NULL,
    app_version character varying(30),
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: devices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.devices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: devices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.devices_id_seq OWNED BY public.devices.id;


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
-- Name: error_reports; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.error_reports (
    id bigint NOT NULL,
    fingerprint character varying(40) NOT NULL,
    source character varying(10) NOT NULL,
    title character varying(500) NOT NULL,
    place character varying(300),
    count integer DEFAULT 1 NOT NULL,
    version character varying(30),
    sample jsonb,
    first_seen_at timestamp(0) without time zone NOT NULL,
    last_seen_at timestamp(0) without time zone NOT NULL,
    resolved_at timestamp(0) without time zone
);


--
-- Name: error_reports_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.error_reports_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: error_reports_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.error_reports_id_seq OWNED BY public.error_reports.id;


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
    profile_image character varying(255),
    status_override character varying(20),
    status_override_at timestamp(0) without time zone,
    status_override_by bigint,
    born_on date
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
    updated_at timestamp(0) without time zone,
    verified_at timestamp(0) without time zone,
    proven_at timestamp(0) without time zone,
    proof_status character varying(20),
    proof_checked_at timestamp(0) without time zone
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
-- Name: invitation_alerts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invitation_alerts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    offer_id bigint NOT NULL,
    told_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: invitation_alerts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invitation_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invitation_alerts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invitation_alerts_id_seq OWNED BY public.invitation_alerts.id;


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
-- Name: login_codes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.login_codes (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    code_hash character varying(64) NOT NULL,
    link_hash character varying(64) NOT NULL,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    purpose character varying(10) DEFAULT 'login'::character varying NOT NULL
);


--
-- Name: login_codes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.login_codes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: login_codes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.login_codes_id_seq OWNED BY public.login_codes.id;


--
-- Name: membership_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.membership_requests (
    id bigint NOT NULL,
    type character varying(20) NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    email character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    handle character varying(60),
    business_name character varying(255),
    details jsonb NOT NULL,
    proof_path character varying(255),
    ip character varying(45),
    reviewed_by bigint,
    reviewed_at timestamp(0) without time zone,
    decision_reason character varying(255),
    admin_note text,
    invite_token_hash character varying(64),
    invite_expires_at timestamp(0) without time zone,
    invited_at timestamp(0) without time zone,
    accepted_at timestamp(0) without time zone,
    user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: membership_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.membership_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: membership_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.membership_requests_id_seq OWNED BY public.membership_requests.id;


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
-- Name: offer_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.offer_slots (
    id bigint NOT NULL,
    offer_id bigint NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    ends_at timestamp(0) without time zone,
    capacity smallint DEFAULT '1'::smallint NOT NULL,
    party_size_max smallint DEFAULT '1'::smallint NOT NULL,
    instant_book boolean DEFAULT false NOT NULL,
    instant_min_tier character varying(20),
    is_blackout boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    any_time boolean DEFAULT false NOT NULL
);


--
-- Name: offer_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.offer_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: offer_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.offer_slots_id_seq OWNED BY public.offer_slots.id;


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
    name character varying(255),
    code character varying(5) NOT NULL,
    gallery jsonb,
    custom_terms text,
    rewards jsonb,
    deliver_days smallint DEFAULT '14'::smallint NOT NULL,
    content_reuse character varying(8) DEFAULT 'none'::character varying NOT NULL,
    repeat_allowed boolean DEFAULT false NOT NULL,
    announced_at timestamp(0) without time zone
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
-- Name: personal_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;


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
-- Name: reports; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reports (
    id bigint NOT NULL,
    reporter_user_id bigint,
    reporter_name character varying(255),
    reporter_email character varying(255),
    subject character varying(20) NOT NULL,
    reported_user_id bigint,
    offer_id bigint,
    collaboration_id bigint,
    about character varying(255) DEFAULT ''::character varying NOT NULL,
    reason character varying(30) NOT NULL,
    details text,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    decision_note text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: reports_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.reports_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: reports_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.reports_id_seq OWNED BY public.reports.id;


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
-- Name: site_texts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.site_texts (
    key character varying(60) NOT NULL,
    body text NOT NULL,
    updated_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: social_lookups; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.social_lookups (
    id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    handle character varying(255) NOT NULL,
    followers bigint,
    status character varying(20) NOT NULL,
    error character varying(255),
    failures smallint DEFAULT '0'::smallint NOT NULL,
    checked_at timestamp(0) without time zone NOT NULL,
    retry_after timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: social_lookups_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.social_lookups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: social_lookups_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.social_lookups_id_seq OWNED BY public.social_lookups.id;


--
-- Name: support_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.support_messages (
    id bigint NOT NULL,
    ticket_id bigint NOT NULL,
    user_id bigint,
    staff boolean DEFAULT false NOT NULL,
    body text,
    attachment_path character varying(255),
    attachment_mime character varying(255),
    attachment_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: support_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.support_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: support_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.support_messages_id_seq OWNED BY public.support_messages.id;


--
-- Name: support_tickets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.support_tickets (
    id bigint NOT NULL,
    code character varying(5) NOT NULL,
    user_id bigint NOT NULL,
    subject character varying(120) NOT NULL,
    last_message_at timestamp(0) without time zone,
    member_read_up_to bigint DEFAULT '0'::bigint NOT NULL,
    staff_read_up_to bigint DEFAULT '0'::bigint NOT NULL,
    closed_at timestamp(0) without time zone,
    closed_by bigint,
    closed_by_staff boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    brand_profile_id bigint
);


--
-- Name: support_tickets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.support_tickets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: support_tickets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.support_tickets_id_seq OWNED BY public.support_tickets.id;


--
-- Name: team_invites; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.team_invites (
    id bigint NOT NULL,
    brand_profile_id bigint NOT NULL,
    email character varying(255) NOT NULL,
    all_locations boolean DEFAULT true NOT NULL,
    location_ids jsonb,
    token_hash character(64) NOT NULL,
    invited_by bigint,
    sent_at timestamp(0) without time zone NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: team_invites_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.team_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: team_invites_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.team_invites_id_seq OWNED BY public.team_invites.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255),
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
    theme_mode character varying(10) DEFAULT 'dark'::character varying NOT NULL,
    accent_color character varying(20) DEFAULT 'lime'::character varying NOT NULL,
    username character varying(255),
    pending_email character varying(255),
    suspended_at timestamp(0) without time zone,
    username_selected_at timestamp(0) without time zone,
    notification_sound_enabled boolean DEFAULT true NOT NULL,
    code character varying(5) NOT NULL,
    card_finish character varying(20) DEFAULT 'standard'::character varying NOT NULL,
    card_shimmer character varying(20) DEFAULT 'matte'::character varying NOT NULL,
    card_number character varying(12),
    admin_role character varying(20),
    card_activated_at timestamp(0) without time zone,
    paused_at timestamp(0) without time zone,
    pause_warned_at timestamp(0) without time zone,
    notification_settings jsonb,
    digest_sent_at timestamp(0) without time zone,
    resumed_at timestamp(0) without time zone,
    setup_done jsonb,
    setup_completed_at timestamp(0) without time zone,
    terms_version character varying(20),
    terms_accepted_at timestamp(0) without time zone,
    guests_see_profile boolean DEFAULT true NOT NULL,
    password_set_at timestamp(0) without time zone,
    current_brand_id bigint,
    CONSTRAINT users_email_unless_brand CHECK (((email IS NOT NULL) OR ((account_type)::text = 'brand'::text))),
    CONSTRAINT users_username_unless_team CHECK (((username IS NOT NULL) OR ((account_type)::text = 'team'::text)))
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
-- Name: admin_actions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_actions ALTER COLUMN id SET DEFAULT nextval('public.admin_actions_id_seq'::regclass);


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
-- Name: blocks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks ALTER COLUMN id SET DEFAULT nextval('public.blocks_id_seq'::regclass);


--
-- Name: brand_levels id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_levels ALTER COLUMN id SET DEFAULT nextval('public.brand_levels_id_seq'::regclass);


--
-- Name: brand_locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_locations ALTER COLUMN id SET DEFAULT nextval('public.brand_locations_id_seq'::regclass);


--
-- Name: brand_profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles ALTER COLUMN id SET DEFAULT nextval('public.brand_profiles_id_seq'::regclass);


--
-- Name: brand_team id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team ALTER COLUMN id SET DEFAULT nextval('public.brand_team_id_seq'::regclass);


--
-- Name: campaign_niches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaign_niches ALTER COLUMN id SET DEFAULT nextval('public.campaign_niches_id_seq'::regclass);


--
-- Name: campaigns id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.campaigns ALTER COLUMN id SET DEFAULT nextval('public.campaigns_id_seq'::regclass);


--
-- Name: cancelled_cards id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cancelled_cards ALTER COLUMN id SET DEFAULT nextval('public.cancelled_cards_id_seq'::regclass);


--
-- Name: collab_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_messages ALTER COLUMN id SET DEFAULT nextval('public.collab_messages_id_seq'::regclass);


--
-- Name: collab_reads id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_reads ALTER COLUMN id SET DEFAULT nextval('public.collab_reads_id_seq'::regclass);


--
-- Name: collaboration_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaboration_events ALTER COLUMN id SET DEFAULT nextval('public.collaboration_events_id_seq'::regclass);


--
-- Name: collaborations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations ALTER COLUMN id SET DEFAULT nextval('public.collaborations_id_seq'::regclass);


--
-- Name: contact_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages ALTER COLUMN id SET DEFAULT nextval('public.contact_messages_id_seq'::regclass);


--
-- Name: content_niches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.content_niches ALTER COLUMN id SET DEFAULT nextval('public.content_niches_id_seq'::regclass);


--
-- Name: conversations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations ALTER COLUMN id SET DEFAULT nextval('public.conversations_id_seq'::regclass);


--
-- Name: devices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devices ALTER COLUMN id SET DEFAULT nextval('public.devices_id_seq'::regclass);


--
-- Name: email_change_otps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_change_otps ALTER COLUMN id SET DEFAULT nextval('public.email_change_otps_id_seq'::regclass);


--
-- Name: email_verification_otps id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verification_otps ALTER COLUMN id SET DEFAULT nextval('public.email_verification_otps_id_seq'::regclass);


--
-- Name: error_reports id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.error_reports ALTER COLUMN id SET DEFAULT nextval('public.error_reports_id_seq'::regclass);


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
-- Name: invitation_alerts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitation_alerts ALTER COLUMN id SET DEFAULT nextval('public.invitation_alerts_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations ALTER COLUMN id SET DEFAULT nextval('public.locations_id_seq'::regclass);


--
-- Name: login_codes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_codes ALTER COLUMN id SET DEFAULT nextval('public.login_codes_id_seq'::regclass);


--
-- Name: membership_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.membership_requests ALTER COLUMN id SET DEFAULT nextval('public.membership_requests_id_seq'::regclass);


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
-- Name: offer_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_slots ALTER COLUMN id SET DEFAULT nextval('public.offer_slots_id_seq'::regclass);


--
-- Name: offers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offers ALTER COLUMN id SET DEFAULT nextval('public.offers_id_seq'::regclass);


--
-- Name: passkeys id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.passkeys ALTER COLUMN id SET DEFAULT nextval('public.passkeys_id_seq'::regclass);


--
-- Name: personal_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);


--
-- Name: push_subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.push_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.push_subscriptions_id_seq'::regclass);


--
-- Name: reports id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports ALTER COLUMN id SET DEFAULT nextval('public.reports_id_seq'::regclass);


--
-- Name: social_lookups id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_lookups ALTER COLUMN id SET DEFAULT nextval('public.social_lookups_id_seq'::regclass);


--
-- Name: support_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_messages ALTER COLUMN id SET DEFAULT nextval('public.support_messages_id_seq'::regclass);


--
-- Name: support_tickets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets ALTER COLUMN id SET DEFAULT nextval('public.support_tickets_id_seq'::regclass);


--
-- Name: team_invites id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites ALTER COLUMN id SET DEFAULT nextval('public.team_invites_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: visits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.visits ALTER COLUMN id SET DEFAULT nextval('public.visits_id_seq'::regclass);


--
-- Name: admin_actions admin_actions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_actions
    ADD CONSTRAINT admin_actions_pkey PRIMARY KEY (id);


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
-- Name: blocks blocks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_pkey PRIMARY KEY (id);


--
-- Name: blocks blocks_user_id_blocked_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_user_id_blocked_user_id_unique UNIQUE (user_id, blocked_user_id);


--
-- Name: brand_levels brand_levels_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_levels
    ADD CONSTRAINT brand_levels_key_unique UNIQUE (key);


--
-- Name: brand_levels brand_levels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_levels
    ADD CONSTRAINT brand_levels_pkey PRIMARY KEY (id);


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
-- Name: brand_team brand_team_brand_profile_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team
    ADD CONSTRAINT brand_team_brand_profile_id_user_id_unique UNIQUE (brand_profile_id, user_id);


--
-- Name: brand_team_locations brand_team_locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team_locations
    ADD CONSTRAINT brand_team_locations_pkey PRIMARY KEY (team_member_id, brand_location_id);


--
-- Name: brand_team brand_team_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team
    ADD CONSTRAINT brand_team_pkey PRIMARY KEY (id);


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
-- Name: cancelled_cards cancelled_cards_card_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cancelled_cards
    ADD CONSTRAINT cancelled_cards_card_number_unique UNIQUE (card_number);


--
-- Name: cancelled_cards cancelled_cards_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cancelled_cards
    ADD CONSTRAINT cancelled_cards_pkey PRIMARY KEY (id);


--
-- Name: collab_messages collab_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_messages
    ADD CONSTRAINT collab_messages_pkey PRIMARY KEY (id);


--
-- Name: collab_reads collab_reads_collaboration_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_reads
    ADD CONSTRAINT collab_reads_collaboration_id_user_id_unique UNIQUE (collaboration_id, user_id);


--
-- Name: collab_reads collab_reads_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_reads
    ADD CONSTRAINT collab_reads_pkey PRIMARY KEY (id);


--
-- Name: collaboration_events collaboration_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaboration_events
    ADD CONSTRAINT collaboration_events_pkey PRIMARY KEY (id);


--
-- Name: collaborations collaborations_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_code_unique UNIQUE (code);


--
-- Name: collaborations collaborations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_pkey PRIMARY KEY (id);


--
-- Name: contact_messages contact_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_pkey PRIMARY KEY (id);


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
-- Name: devices devices_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devices
    ADD CONSTRAINT devices_pkey PRIMARY KEY (id);


--
-- Name: devices devices_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devices
    ADD CONSTRAINT devices_token_unique UNIQUE (token);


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
-- Name: error_reports error_reports_fingerprint_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.error_reports
    ADD CONSTRAINT error_reports_fingerprint_unique UNIQUE (fingerprint);


--
-- Name: error_reports error_reports_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.error_reports
    ADD CONSTRAINT error_reports_pkey PRIMARY KEY (id);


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
-- Name: invitation_alerts invitation_alerts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitation_alerts
    ADD CONSTRAINT invitation_alerts_pkey PRIMARY KEY (id);


--
-- Name: invitation_alerts invitation_alerts_user_id_offer_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitation_alerts
    ADD CONSTRAINT invitation_alerts_user_id_offer_id_unique UNIQUE (user_id, offer_id);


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
-- Name: login_codes login_codes_link_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_codes
    ADD CONSTRAINT login_codes_link_hash_unique UNIQUE (link_hash);


--
-- Name: login_codes login_codes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_codes
    ADD CONSTRAINT login_codes_pkey PRIMARY KEY (id);


--
-- Name: membership_requests membership_requests_invite_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.membership_requests
    ADD CONSTRAINT membership_requests_invite_token_hash_unique UNIQUE (invite_token_hash);


--
-- Name: membership_requests membership_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.membership_requests
    ADD CONSTRAINT membership_requests_pkey PRIMARY KEY (id);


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
-- Name: offer_slots offer_slots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_slots
    ADD CONSTRAINT offer_slots_pkey PRIMARY KEY (id);


--
-- Name: offers offers_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offers
    ADD CONSTRAINT offers_code_unique UNIQUE (code);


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
-- Name: personal_access_tokens personal_access_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);


--
-- Name: personal_access_tokens personal_access_tokens_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);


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
-- Name: reports reports_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: site_texts site_texts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.site_texts
    ADD CONSTRAINT site_texts_pkey PRIMARY KEY (key);


--
-- Name: social_lookups social_lookups_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_lookups
    ADD CONSTRAINT social_lookups_pkey PRIMARY KEY (id);


--
-- Name: social_lookups social_lookups_platform_handle_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_lookups
    ADD CONSTRAINT social_lookups_platform_handle_unique UNIQUE (platform, handle);


--
-- Name: support_messages support_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_messages
    ADD CONSTRAINT support_messages_pkey PRIMARY KEY (id);


--
-- Name: support_tickets support_tickets_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets
    ADD CONSTRAINT support_tickets_code_unique UNIQUE (code);


--
-- Name: support_tickets support_tickets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets
    ADD CONSTRAINT support_tickets_pkey PRIMARY KEY (id);


--
-- Name: team_invites team_invites_brand_profile_id_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites
    ADD CONSTRAINT team_invites_brand_profile_id_email_unique UNIQUE (brand_profile_id, email);


--
-- Name: team_invites team_invites_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites
    ADD CONSTRAINT team_invites_pkey PRIMARY KEY (id);


--
-- Name: team_invites team_invites_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites
    ADD CONSTRAINT team_invites_token_hash_unique UNIQUE (token_hash);


--
-- Name: users users_card_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_card_number_unique UNIQUE (card_number);


--
-- Name: users users_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_code_unique UNIQUE (code);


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
-- Name: admin_actions_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_action_index ON public.admin_actions USING btree (action);


--
-- Name: admin_actions_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_created_at_index ON public.admin_actions USING btree (created_at);


--
-- Name: admin_actions_subject_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_actions_subject_code_index ON public.admin_actions USING btree (subject_code);


--
-- Name: app_notifications_user_id_brand_profile_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_notifications_user_id_brand_profile_id_index ON public.app_notifications USING btree (user_id, brand_profile_id);


--
-- Name: app_notifications_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_notifications_user_id_created_at_index ON public.app_notifications USING btree (user_id, created_at);


--
-- Name: audience_segments_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audience_segments_sort_order_index ON public.audience_segments USING btree (sort_order);


--
-- Name: blocks_blocked_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX blocks_blocked_user_id_index ON public.blocks USING btree (blocked_user_id);


--
-- Name: brand_team_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX brand_team_user_id_index ON public.brand_team USING btree (user_id);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: cancelled_cards_email_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cancelled_cards_email_index ON public.cancelled_cards USING btree (email);


--
-- Name: collab_messages_collaboration_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collab_messages_collaboration_id_id_index ON public.collab_messages USING btree (collaboration_id, id);


--
-- Name: collaboration_events_collaboration_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collaboration_events_collaboration_id_id_index ON public.collaboration_events USING btree (collaboration_id, id);


--
-- Name: collaborations_offer_slot_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collaborations_offer_slot_id_status_index ON public.collaborations USING btree (offer_slot_id, status);


--
-- Name: collaborations_one_active_per_offer; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX collaborations_one_active_per_offer ON public.collaborations USING btree (offer_id, influencer_profile_id) WHERE ((status)::text = ANY ((ARRAY['requested'::character varying, 'waitlisted'::character varying, 'confirmed'::character varying, 'checked_in'::character varying, 'delivered'::character varying, 'disputed'::character varying])::text[]));


--
-- Name: collaborations_status_answer_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collaborations_status_answer_by_index ON public.collaborations USING btree (status, answer_by);


--
-- Name: collaborations_status_deliver_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collaborations_status_deliver_by_index ON public.collaborations USING btree (status, deliver_by);


--
-- Name: collaborations_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX collaborations_status_index ON public.collaborations USING btree (status);


--
-- Name: contact_messages_read_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_read_at_index ON public.contact_messages USING btree (read_at);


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
-- Name: error_reports_last_seen_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX error_reports_last_seen_at_index ON public.error_reports USING btree (last_seen_at);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: influencer_social_accounts_platform_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX influencer_social_accounts_platform_index ON public.influencer_social_accounts USING btree (platform);


--
-- Name: invitation_alerts_told_at_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX invitation_alerts_told_at_created_at_index ON public.invitation_alerts USING btree (told_at, created_at);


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
-- Name: login_codes_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX login_codes_user_id_created_at_index ON public.login_codes USING btree (user_id, created_at);


--
-- Name: membership_requests_email_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX membership_requests_email_index ON public.membership_requests USING btree (email);


--
-- Name: membership_requests_one_open_per_email; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX membership_requests_one_open_per_email ON public.membership_requests USING btree (lower((email)::text)) WHERE (((status)::text = ANY ((ARRAY['pending'::character varying, 'waitlisted'::character varying, 'approved'::character varying])::text[])) AND (accepted_at IS NULL));


--
-- Name: membership_requests_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX membership_requests_status_index ON public.membership_requests USING btree (status);


--
-- Name: offer_slots_offer_id_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX offer_slots_offer_id_starts_at_index ON public.offer_slots USING btree (offer_id, starts_at);


--
-- Name: offers_announced_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX offers_announced_at_index ON public.offers USING btree (announced_at);


--
-- Name: passkeys_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX passkeys_user_id_index ON public.passkeys USING btree (user_id);


--
-- Name: personal_access_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);


--
-- Name: personal_access_tokens_tokenable_type_tokenable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);


--
-- Name: reports_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX reports_status_created_at_index ON public.reports USING btree (status, created_at);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: support_messages_ticket_id_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX support_messages_ticket_id_id_index ON public.support_messages USING btree (ticket_id, id);


--
-- Name: support_tickets_user_id_last_message_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX support_tickets_user_id_last_message_at_index ON public.support_tickets USING btree (user_id, last_message_at);


--
-- Name: admin_actions admin_actions_admin_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_actions
    ADD CONSTRAINT admin_actions_admin_user_id_foreign FOREIGN KEY (admin_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: app_notifications app_notifications_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_notifications
    ADD CONSTRAINT app_notifications_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: app_notifications app_notifications_subject_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_notifications
    ADD CONSTRAINT app_notifications_subject_user_id_foreign FOREIGN KEY (subject_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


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
-- Name: blocks blocks_blocked_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_blocked_user_id_foreign FOREIGN KEY (blocked_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: blocks blocks_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.blocks
    ADD CONSTRAINT blocks_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: brand_locations brand_locations_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_locations
    ADD CONSTRAINT brand_locations_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: brand_profiles brand_profiles_status_override_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles
    ADD CONSTRAINT brand_profiles_status_override_by_foreign FOREIGN KEY (status_override_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: brand_profiles brand_profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_profiles
    ADD CONSTRAINT brand_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: brand_team brand_team_added_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team
    ADD CONSTRAINT brand_team_added_by_foreign FOREIGN KEY (added_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: brand_team brand_team_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team
    ADD CONSTRAINT brand_team_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: brand_team_locations brand_team_locations_brand_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team_locations
    ADD CONSTRAINT brand_team_locations_brand_location_id_foreign FOREIGN KEY (brand_location_id) REFERENCES public.brand_locations(id) ON DELETE CASCADE;


--
-- Name: brand_team_locations brand_team_locations_team_member_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team_locations
    ADD CONSTRAINT brand_team_locations_team_member_id_foreign FOREIGN KEY (team_member_id) REFERENCES public.brand_team(id) ON DELETE CASCADE;


--
-- Name: brand_team brand_team_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brand_team
    ADD CONSTRAINT brand_team_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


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
-- Name: collab_messages collab_messages_author_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_messages
    ADD CONSTRAINT collab_messages_author_user_id_foreign FOREIGN KEY (author_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: collab_messages collab_messages_collaboration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_messages
    ADD CONSTRAINT collab_messages_collaboration_id_foreign FOREIGN KEY (collaboration_id) REFERENCES public.collaborations(id) ON DELETE CASCADE;


--
-- Name: collab_messages collab_messages_sender_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_messages
    ADD CONSTRAINT collab_messages_sender_user_id_foreign FOREIGN KEY (sender_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: collab_reads collab_reads_collaboration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_reads
    ADD CONSTRAINT collab_reads_collaboration_id_foreign FOREIGN KEY (collaboration_id) REFERENCES public.collaborations(id) ON DELETE CASCADE;


--
-- Name: collab_reads collab_reads_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collab_reads
    ADD CONSTRAINT collab_reads_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: collaboration_events collaboration_events_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaboration_events
    ADD CONSTRAINT collaboration_events_actor_user_id_foreign FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: collaboration_events collaboration_events_collaboration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaboration_events
    ADD CONSTRAINT collaboration_events_collaboration_id_foreign FOREIGN KEY (collaboration_id) REFERENCES public.collaborations(id) ON DELETE CASCADE;


--
-- Name: collaborations collaborations_brand_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_brand_location_id_foreign FOREIGN KEY (brand_location_id) REFERENCES public.brand_locations(id) ON DELETE SET NULL;


--
-- Name: collaborations collaborations_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: collaborations collaborations_influencer_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_influencer_profile_id_foreign FOREIGN KEY (influencer_profile_id) REFERENCES public.influencer_profiles(id) ON DELETE CASCADE;


--
-- Name: collaborations collaborations_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


--
-- Name: collaborations collaborations_offer_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_offer_slot_id_foreign FOREIGN KEY (offer_slot_id) REFERENCES public.offer_slots(id) ON DELETE SET NULL;


--
-- Name: collaborations collaborations_proposed_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_proposed_slot_id_foreign FOREIGN KEY (proposed_slot_id) REFERENCES public.offer_slots(id) ON DELETE SET NULL;


--
-- Name: collaborations collaborations_reschedule_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.collaborations
    ADD CONSTRAINT collaborations_reschedule_by_user_id_foreign FOREIGN KEY (reschedule_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: contact_messages contact_messages_replied_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_replied_by_foreign FOREIGN KEY (replied_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: contact_messages contact_messages_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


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
-- Name: devices devices_personal_access_token_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devices
    ADD CONSTRAINT devices_personal_access_token_id_foreign FOREIGN KEY (personal_access_token_id) REFERENCES public.personal_access_tokens(id) ON DELETE CASCADE;


--
-- Name: devices devices_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.devices
    ADD CONSTRAINT devices_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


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
-- Name: influencer_profiles influencer_profiles_status_override_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.influencer_profiles
    ADD CONSTRAINT influencer_profiles_status_override_by_foreign FOREIGN KEY (status_override_by) REFERENCES public.users(id) ON DELETE SET NULL;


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
-- Name: invitation_alerts invitation_alerts_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitation_alerts
    ADD CONSTRAINT invitation_alerts_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


--
-- Name: invitation_alerts invitation_alerts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invitation_alerts
    ADD CONSTRAINT invitation_alerts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: login_codes login_codes_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_codes
    ADD CONSTRAINT login_codes_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: membership_requests membership_requests_reviewed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.membership_requests
    ADD CONSTRAINT membership_requests_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: membership_requests membership_requests_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.membership_requests
    ADD CONSTRAINT membership_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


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
-- Name: offer_slots offer_slots_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.offer_slots
    ADD CONSTRAINT offer_slots_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE CASCADE;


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
-- Name: reports reports_collaboration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_collaboration_id_foreign FOREIGN KEY (collaboration_id) REFERENCES public.collaborations(id) ON DELETE SET NULL;


--
-- Name: reports reports_decided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: reports reports_offer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_offer_id_foreign FOREIGN KEY (offer_id) REFERENCES public.offers(id) ON DELETE SET NULL;


--
-- Name: reports reports_reported_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_reported_user_id_foreign FOREIGN KEY (reported_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: reports reports_reporter_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reports
    ADD CONSTRAINT reports_reporter_user_id_foreign FOREIGN KEY (reporter_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: site_texts site_texts_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.site_texts
    ADD CONSTRAINT site_texts_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: support_messages support_messages_ticket_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_messages
    ADD CONSTRAINT support_messages_ticket_id_foreign FOREIGN KEY (ticket_id) REFERENCES public.support_tickets(id) ON DELETE CASCADE;


--
-- Name: support_messages support_messages_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_messages
    ADD CONSTRAINT support_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: support_tickets support_tickets_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets
    ADD CONSTRAINT support_tickets_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE SET NULL;


--
-- Name: support_tickets support_tickets_closed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets
    ADD CONSTRAINT support_tickets_closed_by_foreign FOREIGN KEY (closed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: support_tickets support_tickets_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.support_tickets
    ADD CONSTRAINT support_tickets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: team_invites team_invites_brand_profile_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites
    ADD CONSTRAINT team_invites_brand_profile_id_foreign FOREIGN KEY (brand_profile_id) REFERENCES public.brand_profiles(id) ON DELETE CASCADE;


--
-- Name: team_invites team_invites_invited_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_invites
    ADD CONSTRAINT team_invites_invited_by_foreign FOREIGN KEY (invited_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: users users_current_brand_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_current_brand_id_foreign FOREIGN KEY (current_brand_id) REFERENCES public.brand_profiles(id) ON DELETE SET NULL;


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


-- Dumped from database version 16.16
-- Dumped by pg_dump version 16.16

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
76	2026_11_17_082955_create_personal_access_tokens_table	47
77	2026_11_17_100000_create_offer_slots_table	47
78	2026_11_17_100100_create_collaborations_table	47
79	2026_11_17_100200_create_collaboration_events_table	47
80	2026_11_17_120000_create_membership_requests_table	47
81	2026_11_17_140000_create_collab_messages_tables	47
82	2026_11_19_120000_default_accent_to_lime	47
83	2026_11_19_120100_default_appearance_to_dark	47
84	2026_11_19_130000_add_ratings_reschedule_and_chat_extras	47
85	2026_11_20_100000_add_public_codes	47
86	2026_11_20_110000_add_changes_requested_to_collaborations	47
87	2026_11_20_120000_add_reminders_to_collaborations	47
88	2026_11_20_130000_move_explore_links_to_discover	47
89	2026_11_20_140000_add_card_finish_to_users	47
90	2026_11_20_150000_add_any_time_to_offer_slots	47
91	2026_11_20_150000_add_card_number_to_users	47
92	2026_11_20_160000_shorten_card_numbers	47
93	2026_11_21_100000_add_offer_gallery	47
94	2026_11_21_110000_add_notification_subject	47
95	2026_11_21_120000_add_social_lookups	47
96	2026_11_23_100000_create_contact_messages	47
97	2026_11_23_110000_replace_cash_with_custom_terms	47
98	2026_11_23_120000_add_offer_rewards	47
99	2026_11_24_100000_add_timezone_to_brand_locations	47
100	2026_11_24_110000_add_admin_roles_and_actions	47
101	2026_12_04_100000_point_stored_photo_links_at_app_url	47
102	2026_12_18_100000_create_login_codes_table	47
103	2026_12_18_120000_card_styles_by_status	47
104	2026_12_18_130000_at_most_four_niches	47
105	2026_12_18_140000_card_activation	47
106	2026_12_18_150000_status_set_by_admin	47
107	2026_12_19_100000_conversation_opened	47
108	2026_12_19_110000_support_replies	47
109	2026_12_19_120000_leaving	47
110	2026_12_19_130000_support_tickets	47
111	2026_12_23_100000_login_codes_purpose	47
112	2026_12_23_110000_brand_levels	47
113	2026_12_26_100000_booking_rules	47
114	2026_12_27_100000_notices_and_alerts	47
115	2026_12_27_110000_welcome_back	47
116	2026_12_28_100000_first_setup_and_trust	47
117	2026_12_28_110000_messages_know_the_moment_they_changed	47
118	2026_12_29_100000_team_and_several_brands	47
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 118, true);


--
-- PostgreSQL database dump complete
--


