-- Migration: Add event_type, budget, and preferences columns to events table
-- Run this if your events table doesn't have these columns yet

USE event_management;

-- Add event_type column if it doesn't exist
ALTER TABLE events 
ADD COLUMN IF NOT EXISTS event_type VARCHAR(50) DEFAULT 'general' AFTER status;

-- Add budget column if it doesn't exist
ALTER TABLE events 
ADD COLUMN IF NOT EXISTS budget DECIMAL(10,2) DEFAULT 0.00 AFTER event_type;

-- Add preferences column if it doesn't exist
ALTER TABLE events 
ADD COLUMN IF NOT EXISTS preferences TEXT NULL AFTER budget;

-- Note: IF NOT EXISTS syntax may not work in all MySQL versions
-- If you get an error, check if columns exist first:
-- DESCRIBE events;
-- Then manually add only the missing columns

