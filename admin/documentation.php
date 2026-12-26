<?php
/**
 * Documentation & Printable PDF Guide View.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

$webhook_url  = get_rest_url( null, 'ai-messenger-automation/v1/webhook' );
$verify_token = AMA_Settings::get( 'fb_verify_token' );
$site_name    = get_bloginfo( 'name' ) ?: 'WordPress Store';
$pdf_url      = AMA_PLUGIN_URL . 'assets/docs/AI-Bot-Complete-Guide.pdf';

ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" onclick="window.print();" title="<?php esc_attr_e( 'Print Page', 'ai-messenger-automation' ); ?>">
	<span class="dashicons dashicons-printer"></span>
	<span class="ama-btn-label-desktop"><?php esc_html_e( 'Print', 'ai-messenger-automation' ); ?></span>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'documentation',
	__( 'AI Bot', 'ai-messenger-automation' ),
	__( 'Automates Facebook Messenger replies, matches dress photos, shares age-wise prices, creates confirmed WooCommerce orders, and alerts your team when human help is needed.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

<div class="ama-doc-print-header" style="display: none;">
	<h1><?php echo esc_html( $site_name . ' — AI Bot Complete Documentation' ); ?></h1>
	<p><?php esc_html_e( 'Automates Facebook Messenger replies, matches dress photos, shares age-wise prices, creates confirmed WooCommerce orders, and escalates uncertain chats to your team.', 'ai-messenger-automation' ); ?></p>
	<hr>
</div>

<div class="ama-alert-strip is-healthy" style="margin-bottom: 18px;">
	<div class="ama-alert-text">
		<strong><?php esc_html_e( 'Complete 7-Page PDF Tutorial Ready:', 'ai-messenger-automation' ); ?></strong>
		<span><?php esc_html_e( 'Step-by-step setup, AI rules, 3-case image matching, human-only learning, broadcasting, analytics, logs & security checklist.', 'ai-messenger-automation' ); ?></span>
	</div>
	<div style="display: flex; gap: 8px; flex-wrap: wrap;">
		<a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" rel="noopener noreferrer" class="ama-btn ama-btn-coral ama-btn-sm">
			<span class="dashicons dashicons-external"></span>
			<span><?php esc_html_e( 'Read in Detail (PDF)', 'ai-messenger-automation' ); ?></span>
		</a>
		<a href="<?php echo esc_url( $pdf_url ); ?>" download="AI-Bot-Complete-Guide.pdf" class="ama-btn ama-btn-outline ama-btn-sm">
			<span class="dashicons dashicons-download"></span>
			<span><?php esc_html_e( 'Download PDF', 'ai-messenger-automation' ); ?></span>
		</a>
	</div>
</div>

<div class="ama-doc-grid">
	<!-- 1. Overview -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e( '1. System Overview & Core Modules', 'ai-messenger-automation' ); ?></h2>
		</div>
		<div class="ama-card-body">
			<ul class="ama-check-list">
				<li><strong>Dashboard:</strong> Live KPI cards, 12-day Customer vs AI trend chart, stage arc gauge, recent orders & conversations.</li>
				<li><strong>Live Inbox & Needs Human:</strong> Real-time Messenger workspace with a blinking <code>Needs Human</code> tab whenever AI escalates or fails.</li>
				<li><strong>Catalog & AI Train (3 Tabs):</strong> Separate tabs for <em>Dress Catalog</em> (with Age & Price Builder), <em>Strict Rules & Prompt</em>, and <em>AI Chat Learning</em> (learns only from polite human-agent chats).</li>
				<li><strong>AI Orders & Drafts:</strong> Paginated (20/page) WooCommerce orders with custom date filtering and confirmation safeguard.</li>
				<li><strong>Follow-up & Broadcast:</strong> Date-targeted campaigns for non-ordered customers, 20/page pagination, and date-wise sent report.</li>
				<li><strong>Analytics:</strong> Daily unique customers, replies, revenue, custom date range filter, and 10 dates/page breakdown.</li>
				<li><strong>Logs & Diagnostics:</strong> Day-wise & calendar filtered system logs (20/page) with JSON payload inspector.</li>
			</ul>
		</div>
	</div>

	<!-- 2. Meta Webhook Setup -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e( '2. Meta Developer App & Webhook Setup', 'ai-messenger-automation' ); ?></h2>
		</div>
		<div class="ama-card-body">
			<ol class="ama-step-list">
				<li><strong>Create Meta App:</strong> Go to <code>developers.facebook.com</code> &rarr; My Apps &rarr; Create App &rarr; add <em>Messenger</em>.</li>
				<li><strong>Configure Webhook:</strong> Under Messenger &rarr; Webhooks, enter:
					<br><strong>Callback URL:</strong> <code><?php echo esc_url( $webhook_url ); ?></code>
					<br><strong>Verify Token:</strong> <code><?php echo esc_html( $verify_token ); ?></code>
				</li>
				<li><strong>Subscribe Events:</strong> Enable <code>messages</code> and <code>messaging_postbacks</code> for your Facebook Page.</li>
				<li><strong>Page Access Token:</strong> Generate a permanent token and save it under <em>Facebook & Webhooks</em>, then click <strong>Test Connection</strong>.</li>
			</ol>
		</div>
	</div>

	<!-- 3. AI Engine & Rules -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e( '3. AI Engine & 3-Case Image Matching', 'ai-messenger-automation' ); ?></h2>
		</div>
		<div class="ama-card-body">
			<ul class="ama-check-list">
				<li><strong>Supported Providers:</strong> Google Gemini (Flash), OpenAI (GPT-4o mini / GPT-4o), self-hosted Ollama, or Automatic Fallback.</li>
				<li><strong>Case A — Matched Dress:</strong> Replies with exact name, colors/stock, and ONLY the age-wise price requested.</li>
				<li><strong>Case B — Related / Unmatched Product:</strong> Never guesses prices; triggers <code>Needs Human</code> handover and politely asks for the customer's phone number.</li>
				<li><strong>Case C — Unrelated / Accidental Photo:</strong> Politely informs that we don't sell that type of product or asks if it was sent by mistake.</li>
				<li><strong>Human-Only Polite Learning:</strong> <em>AI Chat Learning</em> reads strictly human-agent conversations, extracts polite tone & reply samples, and strips old prices.</li>
			</ul>
		</div>
	</div>

	<!-- 4. Order Confirmation & Security -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e( '4. Order Safeguard, Handover & Security', 'ai-messenger-automation' ); ?></h2>
		</div>
		<div class="ama-card-body">
			<ul class="ama-check-list">
				<li><strong>Explicit Confirmation:</strong> AI validates live stock & shipping via WooCommerce CRUD APIs, sends a summary, and creates the order ONLY after explicit customer confirmation ("হ্যাঁ", "Yes", "Confirm").</li>
				<li><strong>Auto-Handover & Blinking Alert:</strong> On keyword triggers, unrecognized business photos, or AI failure, AI pauses automatically and highlights the thread in the blinking <code>Needs Human</code> tab.</li>
				<li><strong>Security:</strong> Encrypted API keys/tokens, WordPress nonce & capability checks, sanitized inputs, and webhook signature verification.</li>
				<li><strong>Dark / Light Mode:</strong> Top-right theme switcher with confirmation popup, persisted in browser storage.</li>
			</ul>
		</div>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>
