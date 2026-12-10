-- ============================================================================
-- TallyHo: Microsoft SQL Server Schema & Tables
-- Run as sysadmin / db_owner
-- ============================================================================

IF DB_ID(N'TallyHoDB') IS NULL
BEGIN
    CREATE DATABASE TallyHoDB;
END
GO

USE TallyHoDB;
GO

IF NOT EXISTS (SELECT 1 FROM sys.schemas WHERE name = N'core')
    EXEC(N'CREATE SCHEMA core');
GO

IF NOT EXISTS (SELECT 1 FROM sys.schemas WHERE name = N'live')
    EXEC(N'CREATE SCHEMA live');
GO

IF NOT EXISTS (SELECT 1 FROM sys.schemas WHERE name = N'audit')
    EXEC(N'CREATE SCHEMA audit');
GO

-- ============================================================================
-- CORE SCHEMA: Sessions, Questions, Options
-- ============================================================================

CREATE TABLE core.sessions (
    id                   INT IDENTITY(1,1) PRIMARY KEY,
    room_code            CHAR(6) NOT NULL,
    title                NVARCHAR(160) NOT NULL,
    status               VARCHAR(24) NOT NULL
                         CONSTRAINT CK_sessions_status CHECK (
                             status IN ('LOBBY', 'QUESTION_ACTIVE', 'VOTING_LOCKED', 'RESULTS_REVEAL', 'LEADERBOARD', 'ENDED')
                         ) DEFAULT 'LOBBY',
    active_question_id   INT NULL,
    is_anonymous         BIT NOT NULL DEFAULT 1,
    qa_moderation        BIT NOT NULL DEFAULT 1,
    hide_results         BIT NOT NULL DEFAULT 0,
    host_token_hash      CHAR(64) NOT NULL,
    moderator_token_hash CHAR(64) NOT NULL,
    created_at           DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
    updated_at           DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE UNIQUE INDEX UX_sessions_room_code ON core.sessions(room_code);
GO

CREATE TABLE core.questions (
    id                  INT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL
                        CONSTRAINT FK_questions_session FOREIGN KEY REFERENCES core.sessions(id) ON DELETE CASCADE,
    order_index         INT NOT NULL DEFAULT 0,
    question_type       VARCHAR(24) NOT NULL
                        CONSTRAINT CK_questions_type CHECK (
                            question_type IN ('mcq', 'wordcloud', 'open', 'scale', 'quiz_select', 'quiz_type')
                        ),
    prompt              NVARCHAR(400) NOT NULL,
    timer_seconds       INT NOT NULL DEFAULT 0,
    scale_min           INT NOT NULL DEFAULT 1,
    scale_max           INT NOT NULL DEFAULT 5,
    accepted_text       NVARCHAR(250) NULL,
    started_at          DATETIME2(3) NULL,
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE INDEX IX_questions_session_order ON core.questions(session_id, order_index);
GO

CREATE TABLE core.options (
    id                  INT IDENTITY(1,1) PRIMARY KEY,
    question_id         INT NOT NULL
                        CONSTRAINT FK_options_question FOREIGN KEY REFERENCES core.questions(id) ON DELETE CASCADE,
    label               NVARCHAR(200) NOT NULL,
    order_index         INT NOT NULL DEFAULT 0,
    is_correct          BIT NOT NULL DEFAULT 0
);
GO

CREATE INDEX IX_options_question ON core.options(question_id, order_index);
GO

-- ============================================================================
-- LIVE SCHEMA: Participants, Responses, Q&A, Audience Pulse
-- ============================================================================

CREATE TABLE live.participants (
    id                  INT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL
                        CONSTRAINT FK_participants_session FOREIGN KEY REFERENCES core.sessions(id) ON DELETE CASCADE,
    client_token_hash   CHAR(64) NOT NULL,
    nickname            NVARCHAR(60) NOT NULL DEFAULT N'Anonymous',
    role                VARCHAR(16) NOT NULL
                        CONSTRAINT CK_participants_role CHECK (role IN ('attendee', 'moderator', 'master'))
                        DEFAULT 'attendee',
    score               INT NOT NULL DEFAULT 0,
    joined_at           DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE UNIQUE INDEX UX_participants_session_token ON live.participants(session_id, client_token_hash);
CREATE INDEX IX_participants_session_role ON live.participants(session_id, role);
GO

CREATE TABLE live.responses (
    id                  INT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL
                        CONSTRAINT FK_responses_session FOREIGN KEY REFERENCES core.sessions(id),
    question_id         INT NOT NULL
                        CONSTRAINT FK_responses_question FOREIGN KEY REFERENCES core.questions(id) ON DELETE CASCADE,
    participant_id      INT NOT NULL
                        CONSTRAINT FK_responses_participant FOREIGN KEY REFERENCES live.participants(id),
    option_id           INT NULL,
    text_value          NVARCHAR(250) NULL,
    numeric_value       INT NULL,
    response_time_ms    INT NOT NULL DEFAULT 0,
    points_awarded      INT NOT NULL DEFAULT 0,
    is_hidden           BIT NOT NULL DEFAULT 0,
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE UNIQUE INDEX UX_responses_one_per_participant ON live.responses(question_id, participant_id);
CREATE INDEX IX_responses_question_visible ON live.responses(question_id, is_hidden);
GO

CREATE TABLE live.qa_items (
    id                  INT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL
                        CONSTRAINT FK_qa_session FOREIGN KEY REFERENCES core.sessions(id) ON DELETE CASCADE,
    participant_id      INT NOT NULL
                        CONSTRAINT FK_qa_participant FOREIGN KEY REFERENCES live.participants(id),
    question_text       NVARCHAR(280) NOT NULL,
    is_anonymous        BIT NOT NULL DEFAULT 1,
    is_pinned           BIT NOT NULL DEFAULT 0,
    merged_into_id      INT NULL,
    upvotes             INT NOT NULL DEFAULT 0,
    status              VARCHAR(16) NOT NULL
                        CONSTRAINT CK_qa_status CHECK (status IN ('pending', 'approved', 'rejected', 'answered'))
                        DEFAULT 'pending',
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE INDEX IX_qa_session_status ON live.qa_items(session_id, status, is_pinned DESC, upvotes DESC);
GO

CREATE TABLE live.qa_votes (
    qa_item_id          INT NOT NULL
                        CONSTRAINT FK_qavotes_item FOREIGN KEY REFERENCES live.qa_items(id) ON DELETE CASCADE,
    participant_id      INT NOT NULL
                        CONSTRAINT FK_qavotes_participant FOREIGN KEY REFERENCES live.participants(id),
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME(),
    CONSTRAINT PK_qa_votes PRIMARY KEY (qa_item_id, participant_id)
);
GO

CREATE TABLE live.pulse_events (
    id                  BIGINT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL
                        CONSTRAINT FK_pulse_session FOREIGN KEY REFERENCES core.sessions(id) ON DELETE CASCADE,
    participant_id      INT NOT NULL
                        CONSTRAINT FK_pulse_participant FOREIGN KEY REFERENCES live.participants(id),
    pulse_type          VARCHAR(16) NOT NULL
                        CONSTRAINT CK_pulse_type CHECK (pulse_type IN ('agree', 'clarity', 'great')),
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO

CREATE INDEX IX_pulse_session_recent ON live.pulse_events(session_id, created_at DESC);
GO

-- ============================================================================
-- AUDIT SCHEMA: Append-only moderation & export trail
-- ============================================================================

CREATE TABLE audit.moderation_logs (
    id                  BIGINT IDENTITY(1,1) PRIMARY KEY,
    session_id          INT NOT NULL,
    action_type         VARCHAR(40) NOT NULL,
    target_table        VARCHAR(40) NOT NULL,
    target_id           INT NOT NULL,
    actor_label         NVARCHAR(80) NOT NULL,
    created_at          DATETIME2(3) NOT NULL DEFAULT SYSUTCDATETIME()
);
GO
