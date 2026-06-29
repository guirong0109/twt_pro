# Digital Library and Book Reservation System

A PHP and MySQL web application for browsing books, reading digital titles, reserving physical copies, and managing library operations. Built as a TWT6223 Web Techniques and Applications project.

## Technologies Used

- **PHP 8+** — server-side logic, session handling, form processing
- **MySQL** — relational database with InnoDB tables and foreign keys
- **HTML5 / CSS3** — responsive layout with custom properties and flexbox/grid
- **Vanilla JavaScript** — AJAX autocomplete, confirmation modals, carousel, client-side validation
- **XAMPP** — local development environment (Apache + MySQL)

## Folder Structure

```text
TWT6223_Project/
│
├── admin/                          Admin-only pages
│   ├── dashboard.php               Admin overview (stats, alerts, quick actions)
│   ├── manage_books.php            List books with search, filters, sort, pagination, edit/delete actions
│   ├── add_book.php                Add a new book record
│   ├── edit_book.php               Edit an existing book
│   ├── delete_book.php             Delete a book (POST handler)
│   ├── book_suggestions.php        JSON endpoint for book search autocomplete
│   ├── manage_reservations.php     List, filter, search, and process reservations
│   ├── reservation_suggestions.php JSON endpoint for reservation search autocomplete
│   ├── manage_announcements.php    List announcements with toggle/delete confirmation modals
│   ├── announcement_form.php       Add or edit announcement (confirmation modals, image upload, validation)
│   └── delete_announcement.php     Delete an announcement (POST handler, removes uploaded image)
│
├── assets/                         Static frontend resources
│   ├── background/
│   │   └── login-bg.mp4            Video background for login/register pages
│   ├── css/
│   │   ├── style.css               Main stylesheet (layout, cards, modals, carousel, responsive)
│   │   └── admin.css               Admin-specific overrides (action buttons, row highlights)
│   ├── images/
│   │   └── covers/                 Local book cover images (optional)
│   ├── js/
│   │   ├── auth.js                 Login/register form behaviour
│   │   ├── books.js                Book search autocomplete and catalogue interactions
│   │   ├── reservations.js         Cancel reservation modal logic
│   │   └── admin.js                Admin modals, reservation suggestions, book type toggles
│   └── uploads/
│       ├── profile_photos/         User-uploaded profile pictures
│       └── announcements/          Admin-uploaded banner images
│
├── auth/                           Authentication pages
│   ├── login.php                   User/admin login form
│   ├── register.php                New user registration
│   ├── logout.php                  Destroy session and redirect
│   └── profile.php                 Edit own profile (username, email, phone, photo)
│
├── books/                          Book catalogue pages
│   ├── book_list.php               Combined browse and search catalogue
│   ├── search_book.php             Redirect handler for legacy search links
│   ├── search_suggestions.php      JSON endpoint for book search autocomplete
│   └── book_details.php            Single book detail view with reserve/read actions
│
├── config/
│   └── database.php                MySQL connection (mysqli, credentials loaded from env/defaults)
│
├── includes/                       Shared partials
│   ├── header.php                  HTML head, navbar, toast notifications, logout modal
│   ├── footer.php                  Closing main + footer element
│   ├── auth_check.php              Require login; redirect guests to login page
│   └── admin_check.php             Require admin role; redirect non-admins
│
├── reservations/                   User reservation pages
│   ├── reserve_book.php            Create a new reservation (POST handler)
│   ├── my_reservations.php         List own reservations with filters, search suggestions, sort, and cancel action
│   ├── cancel_reservation.php      Cancel a reservation (POST handler)
│   └── reservation_suggestions.php JSON endpoint for user reservation search autocomplete
│
├── sql/
│   └── database.sql                Full schema + sample data (users, books, reservations, announcements)
│
└── index.php                       Normal user dashboard (carousel, notices, stats, activity)
```
## Important Project Folder Name

When placing the project inside XAMPP, the project folder name **must remain exactly**:

```text
TWT6223_Project
```

Therefore, the correct folder path should be:

```text
C:\xampp\htdocs\TWT6223_Project
```

The application expects to run at:

```text
http://localhost/TWT6223_Project/
```

Please do not rename the project folder to another name, because several internal links and paths use `/TWT6223_Project/`. If the folder name is changed, some pages, images, CSS, JavaScript files, uploads, or redirects may not load correctly. 

Before opening the application, please also make sure the database has been created and imported by following the database setup steps below.

## Database Setup

1. Start Apache and MySQL in XAMPP.
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Create a new database named `digital_library` with collation `utf8mb4_unicode_ci`.
4. Select the database, go to the **Import** tab, and import `sql/database.sql`.
5. The import creates four tables and inserts sample data:
   - **users** — 1 admin account + registered users
   - **books** — 7 sample books (physical, digital, and both types)
   - **reservations** — empty initially
   - **announcements** — 1 banner + 4 notices

### Default Admin Account

| Email             | Password  |
|-------------------|-----------|
| admin@library.com | admin123  |

### Database Tables

| Table           | Purpose                                                              |
|-----------------|----------------------------------------------------------------------|
| `users`         | Normal users and admins (bcrypt passwords, profile fields)           |
| `books`         | Book catalogue with type, copies, cover images, online URLs          |
| `reservations`  | Full reservation lifecycle (Pending → Approved → Claimed → Returned) |
| `announcements` | Banners (carousel) and notices managed by admins                     |

## How to Use

### As a Normal User

1. Open `http://localhost/TWT6223_Project/auth/register.php` and create an account.
2. Log in at `http://localhost/TWT6223_Project/auth/login.php`.
3. **Dashboard** — view the banner carousel, library stats, quick actions, library notices, and your recent activity.
4. **Browse Books & Search** — browse all books, search by title/author/category, and use autocomplete suggestions.
5. **Book Details** — click any book to see full info, read digital books online, or reserve a physical copy.
6. **My Reservations** — view your reservation history with filter panel (search with autocomplete suggestions, status, sort by, order), pagination (10/page), and cancel pending or approved reservations. Search searches book title, author, status, and reservation ID.
7. **Profile** — update your username, email, full name, phone number, and profile photo.

### As an Admin

1. Log in with the default admin account (`admin@library.com` / `admin123`).
2. **Dashboard** — view library statistics, alerts (pending approvals, overdue collections, out-of-stock books), and recent reservation requests.
3. **Manage Books** — view all books with search bar (autocomplete suggestions from book title, author, category, ISBN, and type), filter panel (book type, category, availability, copy status), sortable table headers (title, category, available copies, total copies) with directional indicators (▲/▼), pagination (10 per page), and add/edit/delete actions with confirmation modals.
4. **Reservations** — search with autocomplete, filter panel (status, sort by, order), column header sorting, pagination (10/page), approve/reject/cancel/claim/return/expire reservations with confirmation modals.
5. **Announcements** — create poster-style banners (shown in the homepage carousel) and text notices (shown in the Library Notices list). All create, update, delete, and toggle actions use confirmation modals. Upload wide poster images (recommended 1600×500 px or 1200×400 px) for banners.
6. **Profile** — update your admin profile details and photo.

### Key Features

- **Combined catalogue** — browse and search on one page with autocomplete suggestions
- **Admin book management** — search with autocomplete (title/author/category/ISBN/type), filter panel (type, category, availability, copy status), sortable table headers with directional indicators, pagination (10/page), and add/edit/delete with confirmation modals
- **Reservation date & time** — `reserved_date` stores full DATETIME (TIMESTAMP); displayed as "15 Jun 2026, 11:30 AM" across all pages
- **User reservation search suggestions** — autocomplete dropdown based on the logged-in user's own reservations (book title, author, status, date, reservation ID)
- **Reservation filtering & sorting** — filter panel with search, status dropdown, sort-by and order controls; column header sorting with directional indicators
- **Pagination** — 10 records per page on both user and admin reservation tables
- **Reservation workflow** — Pending → Approved (3-day pickup deadline) → Claimed → Returned, with cancel at any stage
- **Confirmation modals** — all destructive or important actions require modal confirmation, including add/edit/delete books, reservation actions, and announcement management
- **Banner carousel** — poster-style display at 380px height, auto-plays (4.5s), pause-on-hover, touch-swipe, arrow/dot navigation. Images use `object-fit: contain` on a dark background for clean poster presentation with a subtle caption bar at the bottom. Falls back to a gradient text slide when no image is uploaded.
- **Admin-managed announcements** — database-driven banners and notices with scheduling, image upload, and confirmation modals on all actions (create, update, delete, toggle active/inactive)
- **Toast notifications** — success and error messages with auto-dismiss
- **Book form validation** — client-side and server-side validation for book add/edit (title, author, type, copies, online URL required for digital books)
- **Responsive design** — works on desktop, tablet, and mobile
- **Accessibility** — respects `prefers-reduced-motion`, semantic HTML, keyboard-friendly modals

## Announcements System

Admins manage announcements from **Manage Announcements** in the admin nav. There are two types:

### Banner Announcements (Carousel Posters)

- Appear as poster slides in the homepage carousel.
- Best used with a **wide image**: recommended **1600 × 500 px** or **1200 × 400 px**.
- Uploaded images display cleanly using `object-fit: contain` on a dark background — the image is the main focus.
- A subtle caption with the title appears at the bottom of the slide.
- If no image is uploaded, the banner falls back to a gradient slide showing title and content.
- The carousel is **380px** tall on desktop, auto-plays every 4.5 seconds, and supports arrow navigation, dot indicators, pause-on-hover, and touch swipe.

### Notice Announcements

- Appear as text cards in the **Library Notices** list on the user dashboard.
- Title and content are required.
- No image needed.

### Confirmation Modals

All announcement actions require confirmation before executing:

| Action              | Modal Message                                                                      |
|---------------------|------------------------------------------------------------------------------------|
| Create              | "Are you sure you want to create this announcement?"                               |
| Update              | "Are you sure you want to update this announcement?"                               |
| Delete              | "Are you sure you want to delete this announcement? This action cannot be undone." |
| Activate/Deactivate | "Are you sure you want to activate/deactivate this announcement?"                  |

### Recommended Banner Image Specs

| Property    | Value                                  |
|-------------|----------------------------------------|
| Format      | JPG, JPEG, PNG, or WebP                |
| Max size    | 2 MB                                   |
| Dimensions  | 1600 × 500 px (ideal) or 1200 × 400 px |
| Aspect ratio| ~3:1 (wide landscape / poster)         |

## Configuration

Database credentials are in `config/database.php`. Default XAMPP values:

```php
$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'digital_library';
```

The application expects to run at `http://localhost/TWT6223_Project/`. If your path differs, update the `$basePath` variable in `includes/header.php` and any hardcoded `/TWT6223_Project/` URLs.
