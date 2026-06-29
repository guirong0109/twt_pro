-- ============================================================
-- Digital Library and Book Reservation System
-- Database: digital_library
-- ============================================================
-- How to import:
--   1. Open phpMyAdmin at http://localhost/phpmyadmin
--   2. Click "New" → name it "digital_library" → utf8mb4_unicode_ci → Create
--   3. Select digital_library → Import tab → choose this file → Go
-- ============================================================

CREATE DATABASE IF NOT EXISTS digital_library
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE digital_library;

-- ============================================================
-- Table: users
-- Stores both normal users (role='user') and admins (role='admin').
-- Admin accounts are inserted manually (see sample data below).
-- Normal users register through register.php.
--
-- username is UNIQUE to prevent duplicate usernames.
-- email is UNIQUE to prevent duplicate email addresses.
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(100)  NOT NULL UNIQUE,
    email      VARCHAR(150)  NOT NULL UNIQUE,
    password   VARCHAR(255)  NOT NULL COMMENT 'bcrypt hash via password_hash()',
    role       ENUM('user','admin') NOT NULL DEFAULT 'user',
    full_name  VARCHAR(150) DEFAULT NULL,
    phone      VARCHAR(30)  DEFAULT NULL,
    profile_photo VARCHAR(255) DEFAULT NULL COMMENT 'Relative path such as assets/uploads/profile_photos/file.jpg',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
-- "ENGINE=InnoDB" (MySQL)
-- = Specifies the storage engine for a MySQL/MariaDB table.
-- = InnoDB = supports transactions (COMMIT/ROLLBACK), foreign keys, row-level locking, and crash recovery.
-- = It's the default engine in MySQL 5.5+ and MariaDB 10.2+, so writing it explicitly is often redundant but adds clarity.
-- = Prefer InnoDB over MyISAM for any app that needs data integrity or concurrent access.

-- ============================================================
-- Table: books
-- Stores physical books, digital books, or both.
-- type: 'physical', 'digital', or 'both'
-- cover_image: URL (https://...) or relative path (assets/images/covers/...)
-- online_book_url: link for digital reading (NULL for physical-only)
-- available_copies is updated automatically when reservations are
-- approved, returned, cancelled, or expired.
-- ============================================================
CREATE TABLE IF NOT EXISTS books (
    book_id          INT AUTO_INCREMENT PRIMARY KEY,
    book_title       VARCHAR(255) NOT NULL,
    author           VARCHAR(255) NOT NULL,
    isbn             VARCHAR(20)  DEFAULT NULL,
    category         VARCHAR(100) DEFAULT NULL,
    description      TEXT         DEFAULT NULL,
    cover_image      VARCHAR(500) DEFAULT NULL COMMENT 'URL or relative path to cover image',
    book_type        ENUM('physical','digital','both') NOT NULL DEFAULT 'physical',
    total_copies     INT NOT NULL DEFAULT 1  COMMENT 'Total physical copies owned',
    available_copies INT NOT NULL DEFAULT 1  COMMENT 'Copies currently available for reservation',
    online_book_url  VARCHAR(500) DEFAULT NULL COMMENT 'External link for online reading',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- Table: reservations
-- Tracks the full lifecycle of each physical book reservation.
-- Status flow:
--   Pending → Approved → Claimed → Returned
--   Pending → Rejected
--   Approved → Cancelled   (copy released)
--   Approved → Expired     (deadline passed, copy released)
--   Pending  → Cancelled   (user cancels before approval)
-- ============================================================
CREATE TABLE IF NOT EXISTS reservations (
    reservation_id     INT AUTO_INCREMENT PRIMARY KEY,
    user_id            INT NOT NULL,
    book_id            INT NOT NULL,
    reservation_status ENUM(
        'Pending','Approved','Claimed','Returned',
        'Rejected','Cancelled','Expired'
    ) NOT NULL DEFAULT 'Pending',
    reserved_date  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    approved_date  DATETIME     DEFAULT NULL,
    pickup_deadline DATETIME    DEFAULT NULL COMMENT '3 days after approval date',
    claimed_date   DATETIME     DEFAULT NULL,
    returned_date  DATETIME     DEFAULT NULL,
    cancelled_date DATETIME     DEFAULT NULL,
    created_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    -- Foreign keys: cascading delete keeps the tables clean
    FOREIGN KEY (user_id) REFERENCES users(id)      ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(book_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Sample Data: Admin Account
-- Email: admin@library.com  |  Password: admin123
-- Hash generated with: password_hash('admin123', PASSWORD_DEFAULT)
-- ============================================================
-- NOTE: If login fails, regenerate the hash:
--   php -r "echo password_hash('admin123', PASSWORD_DEFAULT);"
-- Then replace the hash below and re-import.
-- ============================================================
INSERT INTO users (username, email, password, role) VALUES
(
    'Admin',
    'admin@library.com',
    '$2y$10$9QECBR9jsRyn/2lGzG9Zmubb/z8XUKjNScnhUQHfyG6ryktGpMOAi',
    'admin'
);

-- ============================================================
-- Table: announcements
-- Stores library announcements and banner carousel items.
-- type: 'banner' (shown in carousel) or 'notice' (shown in notices list)
-- is_active: 1 = visible, 0 = hidden
-- display_order: lower numbers shown first
-- start_date / end_date: optional scheduling (NULL = no limit)
-- image_path: optional path to a banner image
-- ============================================================
CREATE TABLE IF NOT EXISTS announcements (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(255) NOT NULL,
    content       TEXT         NOT NULL,
    announcement_type ENUM('banner','notice') NOT NULL DEFAULT 'notice',
    image_path    VARCHAR(500) DEFAULT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    display_order INT          NOT NULL DEFAULT 0,
    start_date    DATE         DEFAULT NULL,
    end_date      DATE         DEFAULT NULL,
    created_by    INT          NOT NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Sample Data: Announcements
-- ============================================================
INSERT INTO announcements (title, content, announcement_type, image_path, is_active, display_order, start_date, end_date, created_by) VALUES
(
    'Welcome to Digital Library',
    'Explore our growing collection of digital and physical books. Reserve your copy today!',
    'banner',
    'assets/uploads/announcements/Welcome to Digital Library.png',
    1,
    0,
    NULL,
    NULL,
    1
),
(
    'New Digital Books Now Available',
    'Browse our latest collection of digital books available for online reading and reservation.',
    'banner',
    'assets/uploads/announcements/New Digital Books Now Available.png',
    1,
    1,
    NULL,
    NULL,
    1
),
(
    'New Digital Books Available',
    'Explore our growing collection of digital books. Read online anytime, anywhere.',
    'notice',
    NULL,
    1,
    2,
    NULL,
    NULL,
    1
),
(
    'Pickup Reminder',
    'Please collect your approved books before the pickup deadline to avoid expiration.',
    'notice',
    NULL,
    1,
    3,
    NULL,
    NULL,
    1
),
(
    'Check Reservation Status',
    'Keep an eye on your reservation status. Approved books must be collected within 3 days.',
    'notice',
    NULL,
    1,
    4,
    NULL,
    NULL,
    1
),
(
    'Online Reading Available',
    'Selected books offer online reading links. No reservation needed for digital titles.',
    'notice',
    NULL,
    1,
    5,
    NULL,
    NULL,
    1
);

-- ============================================================
-- Sample Data: Books with cover image URLs
-- Cover images use Open Library Covers API (free, no key needed).
-- Format: https://covers.openlibrary.org/b/isbn/<ISBN>-L.jpg
-- ============================================================
INSERT INTO books (book_title, author, isbn, category, description, cover_image, book_type, total_copies, available_copies, online_book_url) VALUES

(
    'Introduction to PHP',
    'John Smith',
    '978-3-16-148410-0',
    'Programming',
    'A beginner-friendly guide to PHP programming covering syntax, forms, sessions, and database integration with MySQL.',
    'https://covers.openlibrary.org/b/isbn/9780596006815-L.jpg',
    'both',
    5, 5,
    'https://www.php.net/manual/en/'
),

(
    'Web Development Basics',
    'Jane Doe',
    '978-0-13-468515-1',
    'Web Development',
    'Learn the fundamentals of HTML, CSS, and JavaScript. Perfect for beginners starting their web development journey.',
    'https://covers.openlibrary.org/b/isbn/9781491950296-L.jpg',
    'physical',
    3, 3,
    NULL
),

(
    'Digital Age Literature',
    'Alice Brown',
    '978-1-23-456789-7',
    'Literature',
    'An exploration of classic and contemporary literature in the digital era. Available as a free online read.',
    'https://covers.openlibrary.org/b/isbn/9780141182803-L.jpg',
    'digital',
    0, 0,
    'https://www.gutenberg.org/'
),

(
    'Database Design Principles',
    'Bob Wilson',
    '978-0-12-345678-9',
    'Database',
    'A practical guide to relational database design, normalization, SQL queries, and database management best practices.',
    'https://covers.openlibrary.org/b/isbn/9780321884497-L.jpg',
    'both',
    4, 4,
    'https://dev.mysql.com/doc/'
),

(
    'JavaScript: The Good Parts',
    'Douglas Crockford',
    '978-0-596-51774-8',
    'Programming',
    'Unearthing the excellence in JavaScript — covers the language''s best features, patterns, and practices for writing reliable code.',
    'https://covers.openlibrary.org/b/isbn/9780596517748-L.jpg',
    'physical',
    2, 2,
    NULL
),

(
    'Clean Code',
    'Robert C. Martin',
    '978-0-13-235088-4',
    'Software Engineering',
    'A handbook of agile software craftsmanship. Learn to write code that is readable, maintainable, and professional.',
    'https://covers.openlibrary.org/b/isbn/9780132350884-L.jpg',
    'physical',
    3, 3,
    NULL
),

(
    'The Great Gatsby',
    'F. Scott Fitzgerald',
    '978-0-7432-7356-5',
    'Fiction',
    'A classic American novel set in the Jazz Age. Follow the mysterious Jay Gatsby and his obsession with the beautiful Daisy Buchanan.',
    'https://covers.openlibrary.org/b/isbn/9780743273565-L.jpg',
    'both',
    4, 4,
    'https://www.gutenberg.org/ebooks/64317'
);
