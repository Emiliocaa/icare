-- Añade un color visual configurable a cada proyecto o proyecto hijo.
USE icare;
SET NAMES utf8mb4;

ALTER TABLE projects
    ADD COLUMN IF NOT EXISTS color CHAR(7) NOT NULL DEFAULT '#9DB2F3' AFTER description;
