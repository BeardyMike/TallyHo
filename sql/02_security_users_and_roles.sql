-- ============================================================================
-- TallyHo: Microsoft SQL Server Least-Privilege Users & Roles
-- Run as sysadmin after 01_schema_and_tables.sql
-- IMPORTANT: Replace placeholder passwords before running in production!
-- ============================================================================

USE master;
GO

IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'tallyho_reader')
    CREATE LOGIN tallyho_reader WITH PASSWORD = N'ChangeMe_Reader_Strong!1', CHECK_POLICY = ON;
GO

IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'tallyho_participant')
    CREATE LOGIN tallyho_participant WITH PASSWORD = N'ChangeMe_Participant_Strong!2', CHECK_POLICY = ON;
GO

IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'tallyho_moderator')
    CREATE LOGIN tallyho_moderator WITH PASSWORD = N'ChangeMe_Moderator_Strong!3', CHECK_POLICY = ON;
GO

IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'tallyho_host')
    CREATE LOGIN tallyho_host WITH PASSWORD = N'ChangeMe_Host_Strong!4', CHECK_POLICY = ON;
GO

USE TallyHoDB;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'tallyho_reader')
    CREATE USER tallyho_reader FOR LOGIN tallyho_reader;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'tallyho_participant')
    CREATE USER tallyho_participant FOR LOGIN tallyho_participant;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'tallyho_moderator')
    CREATE USER tallyho_moderator FOR LOGIN tallyho_moderator;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'tallyho_host')
    CREATE USER tallyho_host FOR LOGIN tallyho_host;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'role_tallyho_reader' AND type = 'R')
    CREATE ROLE role_tallyho_reader;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'role_tallyho_participant' AND type = 'R')
    CREATE ROLE role_tallyho_participant;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'role_tallyho_moderator' AND type = 'R')
    CREATE ROLE role_tallyho_moderator;
GO

IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = N'role_tallyho_host' AND type = 'R')
    CREATE ROLE role_tallyho_host;
GO

-- 1. READER ROLE
GRANT SELECT ON SCHEMA::core TO role_tallyho_reader;
GRANT SELECT ON SCHEMA::live TO role_tallyho_reader;
DENY INSERT, UPDATE, DELETE ON SCHEMA::core TO role_tallyho_reader;
DENY INSERT, UPDATE, DELETE ON SCHEMA::live TO role_tallyho_reader;
DENY SELECT, INSERT, UPDATE, DELETE ON SCHEMA::audit TO role_tallyho_reader;
GO

-- 2. PARTICIPANT ROLE
GRANT SELECT ON SCHEMA::core TO role_tallyho_participant;
GRANT SELECT ON SCHEMA::live TO role_tallyho_participant;
GRANT INSERT ON OBJECT::live.participants TO role_tallyho_participant;
GRANT UPDATE (score, nickname) ON OBJECT::live.participants TO role_tallyho_participant;
GRANT INSERT ON OBJECT::live.responses TO role_tallyho_participant;
GRANT INSERT ON OBJECT::live.qa_items TO role_tallyho_participant;
GRANT UPDATE (upvotes) ON OBJECT::live.qa_items TO role_tallyho_participant;
GRANT INSERT ON OBJECT::live.qa_votes TO role_tallyho_participant;
GRANT INSERT ON OBJECT::live.pulse_events TO role_tallyho_participant;
DENY INSERT, UPDATE, DELETE ON SCHEMA::core TO role_tallyho_participant;
DENY DELETE ON SCHEMA::live TO role_tallyho_participant;
DENY SELECT, INSERT, UPDATE, DELETE ON SCHEMA::audit TO role_tallyho_participant;
GO

-- 3. MODERATOR ROLE
GRANT SELECT ON OBJECT::core.sessions TO role_tallyho_moderator;
GRANT SELECT ON OBJECT::live.qa_items TO role_tallyho_moderator;
GRANT SELECT ON OBJECT::live.participants TO role_tallyho_moderator;
GRANT UPDATE (status, is_pinned, merged_into_id, upvotes) ON OBJECT::live.qa_items TO role_tallyho_moderator;
GRANT INSERT ON OBJECT::audit.moderation_logs TO role_tallyho_moderator;
DENY INSERT, UPDATE, DELETE ON SCHEMA::core TO role_tallyho_moderator;
DENY INSERT, DELETE ON SCHEMA::live TO role_tallyho_moderator;
DENY SELECT, UPDATE, DELETE ON SCHEMA::audit TO role_tallyho_moderator;
GO

-- 4. HOST ROLE
GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::core TO role_tallyho_host;
GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::live TO role_tallyho_host;
GRANT SELECT, INSERT ON SCHEMA::audit TO role_tallyho_host;
DENY UPDATE, DELETE ON SCHEMA::audit TO role_tallyho_host;
GO

ALTER ROLE role_tallyho_reader ADD MEMBER tallyho_reader;
ALTER ROLE role_tallyho_participant ADD MEMBER tallyho_participant;
ALTER ROLE role_tallyho_moderator ADD MEMBER tallyho_moderator;
ALTER ROLE role_tallyho_host ADD MEMBER tallyho_host;
GO
