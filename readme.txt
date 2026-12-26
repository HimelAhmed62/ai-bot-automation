=== AI Bot Automation by Himel ===
Contributors: himelahmed
Tags: woocommerce, facebook, messenger, ai, openai, ollama, chat automation, bangladesh, cod
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.1
WC requires at least: 7.0
WC tested up to: 9.5
Stable tag: 2.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automate Facebook Messenger conversations with Google Gemini, OpenAI and Ollama, query live WooCommerce inventory, and create orders only upon explicit customer confirmation.

== Description ==

Ai Bot automation connects your Facebook Page directly to your WordPress store. Built with an internal state machine and asynchronous queueing via Action Scheduler, it handles customer product inquiries, recommends products, collects delivery information, presents an itemized order summary, and requires explicit final confirmation before creating orders.

No third-party workflow brokers (n8n, Make, Zapier) required. Everything runs 100% inside your WordPress environment.

= Key Features =

* **Native Self-Contained Execution**: No external automation platform required.
* **Multi-Provider AI**: Supports Google Gemini (gemini-3.8-flash default), OpenAI (GPT-4o mini, GPT-4o) and self-hosted Ollama (Llama 3.2, Mistral, Qwen 2.5), plus automatic failover.
* **Live WooCommerce CRUD Integration**: Real-time product search, price lookup, variable product support, and stock checks.
* **Strict Confirmation Safeguard**: Orders are never placed simply because a customer expresses interest. The customer must explicitly confirm the final summary.
* **Idempotency Protection**: Deduplicates webhooks and prevents duplicate order creation.
* **Bengali (Bangla) & English**: Native support for language detection and conversation.
* **Human Handover**: Pause AI anytime for live agent takeover, reply directly from WordPress, and resume AI with one click.
* **Asynchronous Webhook Processing**: Instant HTTP 200 return to Meta, processing events via Action Scheduler or WP-Cron.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/ai-messenger-automation` directory, or install through WordPress Plugins screen directly by uploading `ai-messenger-automation.zip`.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Navigate to **AI Bot** → **Facebook Connection** to configure your Page Access Token, App Secret, and Webhook callback.
4. Navigate to **AI Bot** → **AI Settings** to configure your Google Gemini API Key, OpenAI API Key or Ollama endpoint.
5. Verify your setup using the built-in Connection Testers.

== Frequently Asked Questions ==

= Does this plugin require n8n or Zapier? =
No. The plugin runs entirely inside WordPress.

= Does the AI automatically place orders without permission? =
No. The conversation state machine requires an itemized summary to be displayed first, and will only place the order upon explicit customer affirmation ("হ্যাঁ", "yes", "confirm").

= Can I take over conversations manually? =
Yes. Admins can pause AI and reply directly from the Conversations tab in WordPress.

== Changelog ==

= 1.1.0 =
* Added Google Gemini integration with `gemini-3.8-flash` as primary default engine.
* Added live Meta Webhook Diagnostics & Audit Log dashboard in admin settings.
* Added rich media attachment viewer (images, video, audio, documents) in conversation viewer.
* Added dynamic customer profile name synchronization from Facebook Graph API.
* Fixed admin settings form serialization to preserve prompt line breaks and formatting.
* Added "Reset to Default Instructions" button in AI prompt settings.
* Synchronous real-time webhook event execution option for instant replies.

= 1.0.0 =
* Initial release.

