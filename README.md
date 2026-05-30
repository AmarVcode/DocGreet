# 🏥 DocGreet - Clinic CRM & WhatsApp Notification System

An internal web application designed for a clinic receptionist to manage patient intake, schedule appointments, and automatically send booking/rescheduling links via WhatsApp using a persistent Node.js background worker (Baileys) and a PHP/MySQL frontend.

---

## 🎨 Design System & Aesthetics
DocGreet is designed with a premium, responsive, clean medical aesthetic:
- **Primary Color:** Clinical Teal (`bg-teal-600` / `text-teal-600`) representing cleanliness and trust.
- **Secondary Color:** Mint Emerald (`bg-emerald-500` / `text-emerald-700`) representing vitality and health.
- **Backgrounds:** Ultra-clean clinical gray-blue slate (`bg-slate-50`).
- **Interactive Badges:** Soft pastel status identifiers (Scheduled: Blue, Attended: Green, Rescheduled: Amber, Cancelled: Red).

---

## 📂 System Structure

1. `/frontend` (Standard PHP Hosting)
   - `config.php`: Database credentials and connection pooling initialization (MySQLi).
   - `login.php`: Clean clinical sign-in portal.
   - `logout.php`: Destroys sessions and redirects.
   - `index.php`: Main Dashboard displaying metric panels, AJAX-interactive patient table, and patient directory.
   - `register.php`: Split-pane layout containing the booking intake form and today's schedule timeline.
   - `whatsapp.php`: Shows connection status with pulsing indicators (Gray, Yellow, Green) and the scanned session QR code.
   - `reschedule.php`: Public, mobile-optimized landing page accessible via URL token for patient self-rescheduling.
   - `update_status.php`: Lightweight AJAX backend for instant status updates.

2. `/backend` (Persistent Node.js server)
   - `server.js`: Baileys engine connecting to WhatsApp, listening for incoming chatbot greetings ("Hi"/"Hello" menu options), and scanning the SQL database queue to send outgoing alerts every 5 seconds.

---

## 🗄️ Database Setup (MySQL)

1. Open your database administrator console (e.g. phpMyAdmin, MySQL CLI, WAMP/XAMPP).
2. Create a database named `docgreet` or import the schema:
   - Import the database structure and default seed credentials using the file: [schema.sql](file:///c:/Users/Amar/Documents/GitHub/DocGreet/schema.sql)
3. The SQL schema seeds a default admin account:
   - **Username:** `admin`
   - **Password:** `admin123`

---

## 🚀 Running the Frontend

To run the frontend locally, navigate to `/frontend` and spin up the PHP built-in server (or place it in your Apache `htdocs` directory):

```bash
cd frontend
php -S localhost:8000
```

Visit `http://localhost:8000/login.php` in your browser.

---

## ⚙️ Running the Backend (WhatsApp Daemon)

1. Navigate to `/backend` directory.
2. Install the required Node dependencies:
   ```bash
   cd backend
   npm install
   ```
3. Create a `.env` file in the `/backend` folder to configure database credentials (if they differ from localhost defaults):
   ```env
   DB_HOST=localhost
   DB_USER=root
   DB_PASSWORD=
   DB_NAME=docgreet
   ```
4. Run the background server:
   ```bash
   npm start
   ```
5. Scan the generated QR code inside the **WhatsApp Link** tab in the receptionist portal to link your phone.

---

## 🤖 Chatbot Interactive Options
When patients message the linked clinic WhatsApp number:
- Sending **"Hi"** or **"Hello"** triggers:
  > Hello! Welcome to DocGreet Clinic. 👋
  > Please reply with the number of your choice:
  > 1️⃣ Clinic Operating Hours
  > 2️⃣ Location & Directions
- Replying **"1"** returns clinic operating hours.
- Replying **"2"** returns the address map link.
