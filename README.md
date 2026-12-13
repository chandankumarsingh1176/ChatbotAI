# Multi-Tenant AI Chatbot & Business Knowledge Platform (Laravel)

An enterprise-ready, multi-tenant customer support chatbot platform built with **Laravel**. Each client (`tenant_id`) operates in complete data isolation with its own **Business Knowledge Base**, **Guided FAQ Flows**, **Live Database/REST API Lookups**, **Website Chat Widget**, and **WhatsApp Cloud API Webhook**.

---

## Key Features

- **Multi-Tenant Architecture & Data Isolation:** Strict separation of knowledge documents, chat sessions, leads, settings, and API keys per business (`tenant_id`).
- **Business Knowledge Base (RAG):** Upload `.txt`, `.md`, `.csv`, `.json` files or paste business content directly. Automatically chunks and indexes content for targeted retrieval.
- **Knowledge-Grounded Generative AI:** Supports **Google Gemini** and **OpenAI** models with strict hallucination prevention—answering strictly from approved client knowledge.
- **Conversational Context & Dynamic Suggestions:** Tracks session conversation history for follow-up questions and generates dynamic clickable suggestion chips.
- **Guided Flows & Live Data Lookups:** Build multi-level FAQ button trees and connect external MySQL/MariaDB databases or REST APIs for real-time lookups (e.g., order status).
- **Dual-Channel Support:**
  - **Website Embed Widget:** Lightweight, customizable `<script>` embed with lead capture forms and domain whitelisting.
  - **WhatsApp Cloud API Integration:** Webhook support (`/api/whatsapp/webhook`) using the exact same client knowledge and AI engine.
- **Role-Based Admin Panel:** Includes Dashboard analytics, Chat Transcripts, Lead CSV Exports, Button Analytics, Team Management, Activity Logs, and System Health Checks.
- **Dynamic AI Text-to-SQL Engine:** Automatically inspects connected external MySQL databases (`AutoDatabaseAiService`), generates safe read-only `SELECT` queries from natural language questions, and formats results with contextual follow-up suggestions.

---

## Tech Stack

- **Backend:** PHP 8.2+, Laravel 11/12
- **Database:** MySQL / MariaDB
- **AI Providers:** Google Gemini API (`gemini-3.5-flash-lite` / `gemini-2.5-flash-lite`), OpenAI API (`gpt-4o-mini`)
- **Channels:** Embeddable Vanilla JS Widget, Meta WhatsApp Cloud API
- **Frontend:** Blade Templates, Bootstrap 5, Font Awesome

---

## Installation & Setup

### 1. Clone the Repository
```bash
git clone https://github.com
cd YOUR_REPO_NAME
```

### 2. Install Dependencies
```bash
composer install
```

### 3. Configure Environment
Copy `.env.example` to `.env` and update your database and application settings:
```bash
cp .env.example .env
php artisan key:generate
```

Update `.env`:
```env
APP_NAME="AI Chatbot Platform"
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=botdb_shared
DB_USERNAME=root
DB_PASSWORD=
```

### 4. Run Database Migrations
Import your base SQL schema (`botdb_shared.sql`) if starting fresh, then run Laravel migrations:
```bash
php artisan migrate
```

### 5. Start the Application
```bash
php artisan serve
```
Visit `http://localhost:8000` for the widget demo and `http://localhost:8000/admin/login` for the Admin Panel.

---

## Admin Configuration Guide

1. **Add Business Knowledge:** Navigate to `/admin/knowledge` to add product details, pricing, and policies.
2. **Configure AI Keys:** Go to **Settings -> AI** (`/admin/settings`), select your AI provider (Gemini or OpenAI), and save your encrypted API key.
3. **Embed on Website:** Copy the `<script>` snippet from **Settings -> Embed** and paste it before `</body>` on any website.
4. **Connect WhatsApp:** Point your Meta App Webhook URL to `https://your-domain.com`.

---

## Security Notes

- Never commit `.env`, API keys, or `app/Services/logs/*.log` files to GitHub.
- All tenant API keys and external database credentials are stored encrypted in the database.
