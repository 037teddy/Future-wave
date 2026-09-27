-- Run this SQL in phpMyAdmin to update the users table for email requirements
-- This will make email required and unique, and keep phone unique as well

-- Step 1: Update any existing NULL emails to placeholder values
UPDATE users SET email = CONCAT('user', id, '@temp.placeholder') WHERE email IS NULL OR email = '';

-- Step 2: Remove existing unique constraint on phone if it exists
ALTER TABLE users DROP INDEX phone;

-- Step 3: Make email NOT NULL
ALTER TABLE users MODIFY COLUMN email VARCHAR(150) NOT NULL;

-- Step 4: Add unique constraint on email
ALTER TABLE users ADD UNIQUE INDEX email (email);

-- Step 5: Add unique constraint on phone
ALTER TABLE users ADD UNIQUE INDEX phone (phone);

-- Note: After running this, you should update the temporary email addresses 
-- with real email addresses for existing users
