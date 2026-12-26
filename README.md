<div align="center">

# AI Bot Automation by Himel

**Self-contained Facebook Messenger & WooCommerce AI Sales Automation Plugin for WordPress**

[![Release](https://img.shields.io/github/v/release/HimelAhmed62/ai-bot-automation?color=cb3cff&label=Release)](https://github.com/HimelAhmed62/ai-bot-automation/releases/latest)
[![WordPress](https://img.shields.io/badge/WordPress-6.0%20%E2%80%93%207.2-21759b?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%2B-7f54b3?logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4?logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPLv2-14ca74)](https://www.gnu.org/licenses/gpl-2.0.html)

[Download Latest Release](https://github.com/HimelAhmed62/ai-bot-automation/releases/latest) · [Report an Issue](https://github.com/HimelAhmed62/ai-bot-automation/issues) · [Author Profile](https://github.com/HimelAhmed62)

</div>

---

![AI Bot Automation Dashboard Overview](.github/screenshots/overview-dashboard.jpg)

## Overview

**AI Bot Automation by Himel** connects your Facebook Page directly to WordPress and WooCommerce — with **zero third-party workflow brokers** (no n8n, Make, or Zapier required). Everything runs inside your own WordPress environment with a modern, responsive **Dark & Light** admin portal.

---

## Key Features

### 🤖 Multi-Provider AI Engine
- Supports **Google Gemini**, **OpenAI**, and local **Ollama** models.
- Vision-powered **dress/product image cross-matching** against your catalog.
- Configurable **message batching debounce delay** so multiple rapid customer messages/images receive one cohesive reply.
- Conversation **sequence & time-gap continuity** (no repetitive re-greetings inside active chats).
- Automatic **catalog photo sending** when customers ask to browse collections.

### 💬 Live Inbox & Floating 4-Window Chat Dock
- Real-time **AJAX polling** for instant message updates, `Needs Human` counts, and blinking sidebar/top-bar alerts.
- **Smart Human Handover Detection** — automatically pauses AI and flags `Needs Human` when a customer requests a human agent **or** when the AI promises a representative in its reply.
- **Auto-Clear on Reply** — replying from either **Facebook / Meta Business Suite** or the **WordPress Live Inbox** automatically clears the `Needs Human` alert (`HUMAN_HANDOVER → HUMAN_REPLIED`).
- **Facebook Desktop-style 4-window sliding chat dock** across WordPress with image/sticker support and automatic **scroll-up pagination** for earlier messages.
- Clean single-attachment rendering with deduplication across webhooks and Graph API sync.

### 📦 WooCommerce Orders & Rules
- Guided order collection state machine (product, age/size, name, phone, address, city).
- Explicit **customer confirmation safeguard** before creating WooCommerce orders.
- **Bulk AI analyzer** to extract manual orders from past Messenger conversations.

### 🧠 Catalog & AI Chat Learning
- Three organized tabs: **Strict Rules & Prompt**, **AI Chat Learning**, and **Dress Catalog**.
- Easy **Age & Price Builder** with quick presets and multi-image uploads.
- Learns tone and FAQ style **strictly from polite human-agent replies** (excluding outdated prices).
- Fully visual, editable, and toggleable AI behavior controls — no hardcoded rules.

### 📣 Follow-up & Promotions
- Date-wise audience filtering (**defaulting to `Today`** across every page and section).
- Automatic exclusion of customers who have already ordered.
- Date-grouped **Sent Broadcast Report** with clean pagination (20 per page).

### 📊 Analytics & System Logs
- Daily unique customers, AI vs. human replies, confirmed orders, revenue, and conversion rate.
- Paginated **Daily Breakdown** (10 dates/page) and **System Logs** (20 records/page) with custom date filters.
- Complete built-in PDF guide included (`assets/docs/AI-Bot-Complete-Guide.pdf`).

### 🔒 Security & WordPress Standards
- Nonce verification, capability checks (`manage_options`), strict input unslashing/sanitization, output escaping, and prepared SQL statements.
- Meta webhook HMAC-SHA256 signature verification.
- Passed WordPress Plugin Check with **0 errors**.

---

## Screenshots

### Overview Dashboard
Modern bento dashboard with real-time KPIs, conversation/AI reply trends, revenue bars, and quick time filters.

![Overview Dashboard](.github/screenshots/overview-dashboard.jpg)

### Analytics & Reports
Track unique customers, AI vs. human replies, confirmed orders, conversion rate, and paginated daily breakdowns.

![Analytics & Reports](.github/screenshots/analytics-reports.jpg)

### Live Inbox & Chatbot
Filter by `All`, `AI`, `Needs Human`, `Human`, or `Order Pipeline` with real-time polling, instant handover, and clean attachment previews.

![Live Inbox & Chatbot](.github/screenshots/live-inbox.jpg)

---

## Installation

1. Download **`ai-bot-v2.2.7.zip`** from the [Latest Release](https://github.com/HimelAhmed62/ai-bot-automation/releases/latest).
2. In WordPress Admin, navigate to **Plugins → Add New → Upload Plugin**.
3. Upload the zip file and click **Install Now** (existing installations update cleanly in place using the fixed `ai-messenger-automation/` slug).
4. Activate **AI Bot Automation by Himel** and open **AI Bot** from the WordPress sidebar or top Admin Bar.

### Requirements
- **WordPress:** 6.0+ (tested up to 7.2)
- **WooCommerce:** 7.0+ (tested up to 9.5)
- **PHP:** 8.1+
- **Meta App:** Page Access Token, App Secret, and subscribed Messenger webhook

---

## Author

Developed and maintained by **Himel Ahmed** — [github.com/HimelAhmed62](https://github.com/HimelAhmed62)

---

## License

Licensed under the **GPL v2 or later** — see [gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html).
