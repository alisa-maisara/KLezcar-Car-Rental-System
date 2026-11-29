# KLezcar Car Rental Management System (Web)

> **Student project.** This is a university coursework project. It is not an official KLezcar product and is not affiliated with or endorsed by KLezcar. All data in this repository is fictional sample data.

A web-based car rental management system with customer, staff and manager roles, built on an Oracle database. It was developed as a group project (team of 5) for an ICT course at Universiti Teknologi MARA (UiTM), from March to August 2025.

## Why we built it

KLezcar already had a mobile booking app. We interviewed the company to understand where operations were difficult, then built a web version with extra management features. The problems we focused on were:

- Double bookings that clash with other customers' orders
- Late bookings handled manually over WhatsApp
- Rental and sales amounts calculated by hand, which can lead to over- or undercharging

## Features

### Customer
- Sign up (with selfie upload) and log in
- Search and browse available cars
- Book a car hourly or daily by choosing the date and time
- Booking check that compares the car, date and time to prevent double bookings
- Booking payment page showing the total, calculated from the rate and duration
- Downloadable receipt with the reward discount applied
- Profile with rental history and reward tier

### Staff
- View assigned orders, customers and receipts
- Add cars and view the cars of their own branch

### Manager
- Assign each order to a staff member by branch
- View all customers, receipts and cars across branches
- Manage employees (add staff, set active or inactive status)
- Statistics page with about 15 charts, including daily and monthly sales, sales by branch and by car, rental hours, payment methods and projected next-month revenue

### Reward tiers
Customers earn reward points and a tier: **Gold** (100 points or more), **Silver** (50 or more), otherwise **Bronze**. The tier gives an automatic discount on rentals.

## Database

The system uses an **Oracle** database designed from an entity-relationship diagram (ERD) with these main tables: `USERS`, `CUSTOMER`, `STAFF`, `TIERDISCOUNTS`, `BRANCH`, `CAR`, `RENTAL`, `RENTALDETAIL` and `RECEIPT`. Customers and staff are subclasses of users.

The project includes 17 SQL queries for reporting, such as total sales by day, month, branch and car, total rental hours, payment method counts, top customers, new customers by month, staff by status and projected revenue.

## Tech stack

- PHP
- JavaScript
- HTML
- Oracle Database and SQL
- Sublime Text

## My contribution

- Interviewed the company by video call and used the answers to define the problems and project objectives
- Helped plan the project flow
- Created the customer test data
- Coded the customer modules in PHP, JavaScript and HTML: sign up, login, customer homepage, booking, booking payment and receipt

## Team

Group of 5 UiTM students. [Add teammates' names only if they agree.]

## Screenshots
### homepage page
![Booking page](screenshots/homepage.png)
### Booking page
![Booking page](screenshots/booking.png)
### payment page
![Payment page](screenshots/payment.png)
### receipt page
![Receipt page](screenshots/receipt.png)
### Chart page
![Chart page](screenshots/total_sales_chart.png)

## Running the project

1. Install a PHP server such as XAMPP or WAMP with the PHP **oci8** extension enabled, and Oracle Database (for example Oracle Database Free).
2. In your Oracle database, run `database/klezcar.sql`. It creates the tables and adds fictional sample data.
3. Copy `dbrental.example.php` to `dbrental.php` and enter **your own** Oracle username, password and connection string. Real database logins are not included in this repository.
4. Put the project folder in your server's web folder and open `index.html` in the browser.

Sample logins from the SQL file: customer `CUS001` and staff `STF001`, both with the password `password123` (fictional).

## Status

Completed as coursework in 2025. The project is not under active development.

**Known limitations:** passwords are stored in plain text in this coursework version, so do not reuse real passwords. Car photos and logos are placeholders for demonstration.
