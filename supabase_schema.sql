-- ============================================================================
-- Supabase PostgreSQL Schema & Public Read View (Vercel + Supabase Deployment)
-- Run in Supabase SQL Editor if creating or updating tables manually
-- ============================================================================

CREATE TABLE IF NOT EXISTS profile (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    title VARCHAR(150) NOT NULL,
    hero_description TEXT DEFAULT NULL,
    bio_who TEXT DEFAULT NULL,
    bio_vision TEXT DEFAULT NULL,
    email VARCHAR(100) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    location VARCHAR(100) DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'System Status: Online',
    github_url VARCHAR(255) DEFAULT '',
    linkedin_url VARCHAR(255) DEFAULT '',
    gmail_url VARCHAR(255) DEFAULT '',
    facebook_url VARCHAR(255) DEFAULT ''
);

CREATE TABLE IF NOT EXISTS projects (
    id SERIAL PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    image_url TEXT DEFAULT NULL,
    tags VARCHAR(255) DEFAULT NULL,
    github_url VARCHAR(255) DEFAULT NULL,
    demo_url VARCHAR(255) DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS skills (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    category VARCHAR(100) NOT NULL,
    icon VARCHAR(100) DEFAULT '',
    sort_order INT DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS experiences (
    id SERIAL PRIMARY KEY,
    role_title VARCHAR(150) NOT NULL,
    organization VARCHAR(150) NOT NULL,
    period VARCHAR(100) NOT NULL,
    description TEXT DEFAULT NULL,
    type VARCHAR(50) DEFAULT 'experience',
    sort_order INT DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS messages (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS admin_auth (
    id SMALLINT PRIMARY KEY DEFAULT 1,
    pin_hash VARCHAR(255) NOT NULL,
    recovery_email VARCHAR(150) NOT NULL DEFAULT '',
    recovery_question VARCHAR(255) NOT NULL DEFAULT 'What is your Admin Recovery Key?',
    recovery_answer_hash VARCHAR(255) NOT NULL DEFAULT '',
    is_default_pin SMALLINT NOT NULL DEFAULT 1,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE OR REPLACE VIEW v_portfolio_projects AS
SELECT
    p.id,
    p.title,
    COALESCE(p.description, '') AS description,
    COALESCE(NULLIF(TRIM(p.image_url), ''), '') AS image_url,
    COALESCE(p.tags, '') AS tags,
    COALESCE(NULLIF(TRIM(p.github_url), ''), '') AS github_url,
    COALESCE(NULLIF(TRIM(p.demo_url), ''), '') AS demo_url,
    CASE
        WHEN p.tags IS NULL OR TRIM(p.tags) = '' THEN 0
        ELSE (CHAR_LENGTH(TRIM(p.tags)) - CHAR_LENGTH(REPLACE(TRIM(p.tags), ',', '')) + 1)
    END AS tag_count,
    CASE
        WHEN p.demo_url IS NOT NULL AND TRIM(p.demo_url) <> '' THEN 1
        ELSE 0
    END AS has_live_demo
FROM projects p
ORDER BY p.id DESC;
