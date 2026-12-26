/**
 * Ai Bot automation - Admin Javascript
 */

jQuery(document).ready(function ($) {
	'use strict';

	// 1. Settings Forms AJAX Submission
	$('.ama-form').on('submit', function (e) {
		e.preventDefault();

		var $form = $(this);
		var $btn = $form.find('.ama-save-btn');
		var origHtml = $btn.data('orig-text') || $btn.html();
		$btn.data('orig-text', origHtml);

		$btn.prop('disabled', true).addClass('is-loading').html('<span class="dashicons dashicons-update" style="animation: spin 1s infinite linear; float: none; margin: 0 4px 0 0;"></span> ' + (amaAdmin.i18n.saving || 'Saving...'));

		var formData = $form.serialize();

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_save_settings',
			nonce: amaAdmin.nonce,
			form_data: formData
		})
		.done(function (res) {
			if (res.success) {
				$btn.removeClass('is-loading').addClass('is-success').html('<span class="dashicons dashicons-yes" style="float: none; margin: 0 4px 0 0;"></span> ' + (amaAdmin.i18n.saved || 'Saved!'));
				showToastNotice(res.data.message || 'Settings saved successfully!', 'success');
				setTimeout(function () {
					$btn.removeClass('is-success').html(origHtml).prop('disabled', false);
				}, 2200);
			} else {
				$btn.removeClass('is-loading').html(origHtml).prop('disabled', false);
				showToastNotice(res.data.message || 'Error saving settings.', 'error');
			}
		})
		.fail(function () {
			$btn.removeClass('is-loading').html(origHtml).prop('disabled', false);
			showToastNotice('Network error while saving settings.', 'error');
		});
		});

	// 2. Test Facebook Connection (Header or Card Button)
	$('#btn-test-facebook, .btn-run-fb-test').on('click', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var $result = $('#fb-test-result, .fb-test-result-box');

		$btn.prop('disabled', true).text(amaAdmin.i18n.testing);
		$result.hide().removeClass('success error');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_test_facebook',
			nonce: amaAdmin.nonce
		})
		.done(function (res) {
			$result.show();
			if (res.success) {
				$result.addClass('success').html('<strong>' + res.data.message + '</strong>');
			} else {
				$result.addClass('error').html('<strong>Error:</strong> ' + res.data.message);
			}
		})
		.fail(function () {
			$result.show().addClass('error').html('<strong>Error:</strong> Request failed.');
		})
		.always(function () {
			$btn.prop('disabled', false).html('<span class="dashicons dashicons-update"></span> ' + ( $btn.hasClass('btn-run-fb-test') ? 'Test Connection' : 'Test Facebook Connection' ) );
		});
		});

	// 2.1 Simulate Test Customer Message
	$('#btn-simulate-message').on('click', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var $spinner = $('#sim-spinner');
		var $resultBox = $('#sim-result-box');
		var msg = $('#sim-message-input').val().trim();

		$btn.prop('disabled', true);
		$spinner.addClass('is-active');
		$resultBox.hide().empty();

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_simulate_test_message',
			nonce: amaAdmin.nonce,
			message: msg
		})
		.done(function (res) {
			$resultBox.show();
			if (res.success) {
				var data = res.data;
				var html = '<div class="ama-test-result success">' +
					'<p><strong>✅ ' + data.message + '</strong></p>' +
					'<div style="background:var(--dd-n700, #0a1330); border:1px solid rgba(5,193,104,0.35); color:var(--dd-n100, #ffffff); border-radius:8px; padding:12px; margin:10px 0; font-size:12.5px;">' +
					'<p style="margin:0 0 4px 0;"><strong>👤 Customer:</strong> ' + $('<div>').text(data.customer_text).html() + '</p>' +
					'<p style="margin:0;"><strong>🤖 AI Reply:</strong> ' + $('<div>').text(data.ai_response).html() + '</p>' +
					'</div>' +
					'<a href="' + data.conv_url + '" class="button button-small button-primary" style="margin-top:6px;">' +
					'View Live in Conversations Tab &rarr;</a>' +
					'</div>';
				$resultBox.html(html);
			} else {
				$resultBox.html('<div class="ama-test-result error"><strong>Error:</strong> ' + res.data.message + '</div>');
			}
		})
		.fail(function () {
			$resultBox.show().html('<div class="ama-test-result error"><strong>Error:</strong> Network request failed.</div>');
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	// 2.2 Refresh Webhook Diagnostics
	$('#btn-refresh-diagnostics').on('click', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var originalText = $btn.html();
		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: spin 1s infinite linear;"></span> Refreshing...');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_refresh_webhook_diagnostics',
			nonce: amaAdmin.nonce
		})
		.done(function (res) {
			if (res.success && res.data) {
				var data = res.data;
				$('#diag-events-count').text(data.events_count);
				$('#diag-processed-count').text(data.processed_count);
				$('#diag-failed-count').text(data.failed_count);
				$('#diag-last-event').text(data.last_event);
				if (data.html) {
					$('#diagnostics-table-container').html(data.html);
				}
			} else {
				showToastNotice(res.data && res.data.message ? res.data.message : 'Failed to refresh diagnostics.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Failed to refresh diagnostics. Network error.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).html(originalText);
		});
		});

	// 2.3 Reset Default System Prompt
	$('#btn-reset-default-prompt').on('click', function (e) {
		e.preventDefault();
		if (amaAdmin.defaultPrompt) {
			if (confirm('Are you sure you want to restore the clean default AI instructions?')) {
				$('#system_prompt').val(amaAdmin.defaultPrompt).trigger('input');
				showToastNotice('Default system instructions restored!', 'success');
			}
		}
		});

	// 2.4 Live Prompt Word & Character Counters
	function updatePromptCounters() {
		var text = $('#system_prompt').val() || '';
		var chars = text.length;
		var words = text.trim() ? text.trim().split(/\s+/).length : 0;
		$('#prompt-chars').text(chars.toLocaleString());
		$('#prompt-words').text(words.toLocaleString());
	}
	$('#system_prompt').on('input keyup', updatePromptCounters);
	updatePromptCounters();

	// 2.5 Password / Secret Visibility Toggle
	$(document).on('click', '.ama-toggle-pwd-btn', function (e) {
		e.preventDefault();
		var $btn = $(this);
		var $input = $btn.siblings('input');
		if ($input.attr('type') === 'password') {
			$input.attr('type', 'text');
			$btn.find('.dashicons').removeClass('dashicons-visibility').addClass('dashicons-hidden');
		} else {
			$input.attr('type', 'password');
			$btn.find('.dashicons').removeClass('dashicons-hidden').addClass('dashicons-visibility');
		}
		});

	// 3. Test AI Provider Connection
	$('#btn-test-ai').on('click', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var $result = $('#ai-test-result');
		var provider = $('input[name="ai_provider"]:checked').val() || 'gemini';

		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: spin 1s infinite linear;"></span> ' + amaAdmin.i18n.testing);
		$result.hide().removeClass('success error');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_test_ai',
			nonce: amaAdmin.nonce,
			provider: provider
		})
		.done(function (res) {
			$result.show();
			if (res.success) {
				$result.addClass('success').html('<strong>' + res.data.message + '</strong>');
				showToastNotice('AI connection successful!', 'success');
			} else {
				$result.addClass('error').html('<strong>Error:</strong> ' + res.data.message);
				showToastNotice('AI connection test failed: ' + res.data.message, 'error');
			}
		})
		.fail(function () {
			$result.show().addClass('error').html('<strong>Error:</strong> Request failed.');
			showToastNotice('AI test request failed.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).html('<span class="dashicons dashicons-rest-api"></span> Test AI Connection');
		});
		});

	// Live AI Model Discovery & Token Quota/Limit Display
	var liveModelsCache = { gemini: {}, openai: {}, ollama: {} };

	function formatTokenCount(num) {
		var n = parseInt(num || 0, 10);
		if (!n) return '—';
		if (n >= 1000000) return (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1) + 'M (' + n.toLocaleString() + ')';
		return n.toLocaleString();
	}

	function updateSelectedModelQuotaUI(provider, modelId) {
		if (provider === 'gemini') {
			var meta = liveModelsCache.gemini[modelId];
			if (meta) {
				$('#ama-gemini-input-limit').text(formatTokenCount(meta.input_token_limit));
				$('#ama-gemini-output-limit').text(formatTokenCount(meta.output_token_limit));
			} else {
				$('#ama-gemini-input-limit').text('—');
				$('#ama-gemini-output-limit').text('—');
			}
		}
	}

	function fetchLiveModels(provider, silent) {
		var credential = '';
		if (provider === 'gemini') credential = ($('#gemini_api_key').val() || '').trim();
		else if (provider === 'openai') credential = ($('#openai_api_key').val() || '').trim();
		else if (provider === 'ollama') credential = ($('#ollama_base_url').val() || '').trim();

		var $btn = $('.ama-refresh-models-btn[data-provider="' + provider + '"]');
		var $status = $('#ama-' + provider + '-models-status');
		$btn.prop('disabled', true).find('.dashicons').addClass('ama-spin-icon');
		if (!silent) {
			$status.text('Fetching live active models from API...');
		}

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_fetch_live_models',
			nonce: amaAdmin.nonce,
			provider: provider,
			credential: credential
		})
		.done(function (res) {
			if (!res.success || !res.data || !Array.isArray(res.data.models)) {
				var errMsg = (res.data && res.data.message) ? res.data.message : 'Could not load live models.';
				$status.html('<span style="color:#dc2626;">● ' + $('<div>').text(errMsg).html() + '</span>');
				return;
			}

			var models = res.data.models;
			var stats = res.data.token_stats || {};
			liveModelsCache[provider] = {};

			if (provider === 'gemini') {
				var $sel = $('#gemini_model_select');
				var currentVal = $('#gemini_model').val() || $sel.data('saved-model') || 'gemini-2.5-flash';
				$sel.empty();
				var foundCurrent = false;
				models.forEach(function (m) {
					liveModelsCache.gemini[m.id] = m;
					var limitTag = m.input_token_limit ? (' [' + Math.round(m.input_token_limit / 1000) + 'k in / ' + Math.round((m.output_token_limit || 0) / 1000) + 'k out]') : '';
					var label = m.id + (m.display_name && m.display_name !== m.id ? (' — ' + m.display_name) : '') + limitTag;
					var $opt = $('<option>').val(m.id).text(label);
					if (m.id === currentVal) {
						$opt.prop('selected', true);
						foundCurrent = true;
					}
					$sel.append($opt);
				});
				if (!foundCurrent && currentVal) {
					$sel.prepend($('<option>').val(currentVal).text(currentVal + ' (Saved)').prop('selected', true));
				}
				$sel.append('<option value="custom">Custom / Other Model...</option>');
				$('#gemini_model').hide().val($sel.val());
				updateSelectedModelQuotaUI('gemini', $sel.val());
				if (stats.today_tokens !== undefined) {
					$('#ama-gemini-today-used').text(parseInt(stats.today_tokens || 0, 10).toLocaleString());
					$('#ama-gemini-total-used').text(parseInt(stats.total_tokens || 0, 10).toLocaleString());
				}
				$status.html('<span style="color:#059669; font-weight:600;">● ' + models.length + ' Active Live Models Loaded</span>');
			} else if (provider === 'openai') {
				var $selO = $('#openai_model');
				var curO = $selO.val() || $selO.data('saved-model') || 'gpt-4o-mini';
				$selO.empty();
				var foundO = false;
				models.forEach(function (m) {
					liveModelsCache.openai[m.id] = m;
					var $opt = $('<option>').val(m.id).text(m.id);
					if (m.id === curO) {
						$opt.prop('selected', true);
						foundO = true;
					}
					$selO.append($opt);
				});
				if (!foundO && curO) {
					$selO.prepend($('<option>').val(curO).text(curO + ' (Saved)').prop('selected', true));
				}
				var rl = stats.rate_limits || {};
				if (rl.remaining_tokens) {
					$('#ama-openai-remaining').text(parseInt(rl.remaining_tokens, 10).toLocaleString() + ' / ' + parseInt(rl.limit_tokens || 0, 10).toLocaleString());
				}
				if (rl.remaining_requests) {
					$('#ama-openai-req-remaining').text(parseInt(rl.remaining_requests, 10).toLocaleString() + ' / ' + parseInt(rl.limit_requests || 0, 10).toLocaleString());
				}
				if (stats.today_tokens !== undefined) {
					$('#ama-openai-today-used').text(parseInt(stats.today_tokens || 0, 10).toLocaleString());
				}
				$status.html('<span style="color:#059669; font-weight:600;">● ' + models.length + ' Active Live Models Loaded</span>');
			} else if (provider === 'ollama') {
				var $selOl = $('#ollama_model_select');
				var curOl = $('#ollama_model').val() || $selOl.data('saved-model') || 'llama3.2';
				$selOl.empty();
				models.forEach(function (m) {
					var lbl = m.id + (m.size_gb ? (' (' + m.size_gb + ' GB)') : '');
					var $opt = $('<option>').val(m.id).text(lbl);
					if (m.id === curOl) $opt.prop('selected', true);
					$selOl.append($opt);
				});
				$selOl.show();
				$status.html('<span style="color:#059669; font-weight:600;">● ' + models.length + ' Local Models Available</span>');
			}
		})
		.fail(function () {
			$status.html('<span style="color:#dc2626;">● Network error while fetching live models.</span>');
		})
		.always(function () {
			$btn.prop('disabled', false).find('.dashicons').removeClass('ama-spin-icon');
		});
	}

	$(document).on('click', '.ama-refresh-models-btn', function () {
		fetchLiveModels($(this).data('provider'), false);
	});

	$('#ollama_model_select').on('change', function () {
		$('#ollama_model').val($(this).val());
	});

	$('#gemini_api_key').on('change', function () {
		var v = $(this).val().trim();
		if (v && v !== '********') fetchLiveModels('gemini', false);
	});

	$('#openai_api_key').on('change', function () {
		var v = $(this).val().trim();
		if (v && v !== '********') fetchLiveModels('openai', false);
	});

	// Auto-load live models on AI Settings page load when credentials are present
	if ($('#ama-ai-settings-form').length) {
		if (($('#gemini_api_key').val() || '').trim()) {
			fetchLiveModels('gemini', true);
		}
		if (($('#openai_api_key').val() || '').trim()) {
			fetchLiveModels('openai', true);
		}
	}

	// Gemini model select dynamic toggle
	$('#enable_website_discount').on('change', function () {
		var on = $(this).is(':checked');
		var $wrap = $('#ama-discount-fields-wrap');
		var $badge = $('#ama-discount-status-badge');
		if (on) {
			$wrap.css('display', 'flex').hide().slideDown(150);
			$badge.removeClass('badge-neutral').addClass('badge-success').text('Enabled');
		} else {
			$wrap.slideUp(150);
			$badge.removeClass('badge-success').addClass('badge-neutral').text('Disabled');
		}
	});

	$('#gemini_model_select').on('change', function () {
		var val = $(this).val();
		var $input = $('#gemini_model');
		if (val === 'custom') {
			$input.show().focus();
			updateSelectedModelQuotaUI('gemini', '');
		} else {
			$input.hide().val(val);
			updateSelectedModelQuotaUI('gemini', val);
		}
		});

	// 4. Copy-to-clipboard handler
	$('.copy-btn').on('click', function () {
		var targetId = $(this).data('target');
		var input = document.getElementById(targetId);
		if (!input) return;

		input.select();
		input.setSelectionRange(0, 99999);
		try {
			navigator.clipboard.writeText(input.value);
		} catch (err) {
			document.execCommand('copy');
		}

		var $btn = $(this);
		var origText = $btn.text();
		$btn.text('Copied! ✓').addClass('button-primary');
		showToastNotice('Copied to clipboard!', 'success');
		setTimeout(function () {
			$btn.text(origText).removeClass('button-primary');
		}, 1800);
		});

	// 5. Radio card styling toggle
	function updateVisibleProviderConfig(provider) {
		var $grid = $('#ama-provider-configs-grid');
		if (!$grid.length) return;

		if (provider === 'fallback') {
			$grid.removeClass('is-single-provider');
			$('.ama-provider-config-card').show();
		} else {
			$grid.addClass('is-single-provider');
			$('.ama-provider-config-card').each(function () {
				$(this).toggle($(this).data('provider') === provider);
		});
		}
	}

	$('.ama-radio-card input[type="radio"]').on('change', function () {
		$('.ama-radio-card').removeClass('active');
		$(this).closest('.ama-radio-card').addClass('active');
		updateVisibleProviderConfig($(this).val());
		});

	var $checkedProvider = $('.ama-radio-card input[type="radio"]:checked');
	if ($checkedProvider.length) {
		updateVisibleProviderConfig($checkedProvider.val());
	}

	// 6. View Thread / Open Chat Inspector
	function openConversationThread(convId, psid, name, isTakeover) {
		var initialName = (name && name !== 'Guest' && name !== 'Guest Customer') ? name : 'Customer';
		var initials = initialName.trim().substring(0, 2).toUpperCase() || 'CU';
		$('#chat-customer-name').text(initialName);
		$('#chat-customer-avatar').text(initials);
		$('#chat-customer-psid').text(psid ? ('PSID: ' + psid) : '');
		$('#chat-state-badge').hide();
		$('#chat-context-strip').hide().empty();
		$('#reply-conv-id').val(convId);
		$('#reply-psid').val(psid);

		$('#chat-controls').show();
		$('#chat-composer').show();
		$('.chat-placeholder').hide();
		$('#chat-thread').show().empty().html('<p class="text-muted" style="text-align:center; padding: 20px;">Loading messages...</p>');

		updateTakeoverButton(isTakeover);

		$('.conv-row').removeClass('active-conv-row');
		var $activeRow = $('.conv-row[data-id="' + convId + '"]').addClass('active-conv-row');
		$activeRow.removeClass('is-unread').find('.ama-unread-badge').remove();

		if (window.innerWidth <= 960) {
			var inspectorEl = document.getElementById('ama-chat-inspector');
			if (inspectorEl && inspectorEl.scrollIntoView) {
				inspectorEl.scrollIntoView({ behavior: 'smooth', block: 'start'		});
			}
		}

		// Load messages via AJAX
		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_get_conversation_messages',
			nonce: amaAdmin.nonce,
			conversation_id: convId
		})
		.done(function (res) {
			if (res.success && res.data.messages) {
				var conv = res.data.conversation || {};
				var activeName = (conv.customer_name && conv.customer_name !== 'Guest Customer' && conv.customer_name !== 'Guest')
					? conv.customer_name
					: (name && name !== 'Guest' && name !== 'Guest Customer' ? name : 'Customer');

				if (activeName && activeName !== 'Customer') {
					$('#chat-customer-name').text(activeName);
					$('#chat-customer-avatar').text(activeName.trim().substring(0, 2).toUpperCase());
					var $row = $('.conv-row[data-id="' + convId + '"]');
					$row.find('.ama-inbox-name').text(activeName);
					$row.data('name', activeName);
					$row.find('.ama-open-chat-btn').data('name', activeName);
				}

				if (conv.current_state) {
					$('#chat-state-badge').text(conv.current_state.replace(/_/g, ' ')).show();
				}

				if (typeof conv.human_takeover !== 'undefined') {
					updateTakeoverButton(parseInt(conv.human_takeover, 10) === 1);
				}

				// Render Customer & Order Context Strip
				var ctxParts = [];
				if (conv.customer_phone) {
					ctxParts.push('<span><strong>Phone:</strong> ' + $('<div>').text(conv.customer_phone).html() + '</span>');
				}
				if (conv.customer_address) {
					ctxParts.push('<span><strong>Address:</strong> ' + $('<div>').text(conv.customer_address).html() + '</span>');
				}
				if (conv.latest_order) {
					var ord = conv.latest_order;
					var ordLabel = 'Draft #' + ord.id + ' · ৳' + Math.round(ord.total) + ' (' + ord.status.replace(/_/g, ' ') + ')';
					if (ord.wc_order_id && ord.wc_edit_url) {
						ctxParts.push('<span><strong>Order:</strong> <a href="' + ord.wc_edit_url + '" target="_blank">WC #' + ord.wc_order_id + '</a> · ৳' + Math.round(ord.total) + '</span>');
					} else {
						ctxParts.push('<span><strong>Order:</strong> ' + $('<div>').text(ordLabel).html() + '</span>');
					}
				}
				if (ctxParts.length) {
					$('#chat-context-strip').html(ctxParts.join('<span class="ama-ctx-sep">•</span>')).show();
				}

				renderMessages(res.data.messages, activeName);
			} else {
				$('#chat-thread').html('<p class="text-danger" style="text-align:center;">Failed to load messages.</p>');
			}
		})
		.fail(function () {
			$('#chat-thread').html('<p class="text-danger" style="text-align:center;">Error communicating with server.</p>');
		});
	}

	$(document).on('click', '.ama-open-chat-btn', function (e) {
		e.stopPropagation();
		var convId = $(this).data('id');
		var psid = $(this).data('psid');
		var name = $(this).data('name');
		var isTakeover = parseInt($(this).data('takeover'), 10) === 1;
		openConversationThread(convId, psid, name, isTakeover);
		});

	$(document).on('click', '.conv-row', function (e) {
		if ($(e.target).closest('button, a, input').length) {
			return;
		}
		var convId = $(this).data('id');
		var psid = $(this).data('psid');
		var name = $(this).data('name');
		var isTakeover = parseInt($(this).data('takeover'), 10) === 1;
		openConversationThread(convId, psid, name, isTakeover);
		});

	function updateTakeoverButton(isTakeover) {
		var $btn = $('#btn-toggle-takeover');
		if (isTakeover) {
			$btn.text('Resume AI Automation').removeClass('ama-btn-outline button-secondary').addClass('ama-btn-coral button-primary');
		} else {
			$btn.text('Take Over Conversation').removeClass('ama-btn-coral button-primary').addClass('ama-btn-outline button-secondary');
		}
	}

	function renderAttachmentsHtml(m) {
		var list = m.attachments || null;
		if (!list && m.attachments_json) {
			if (typeof m.attachments_json === 'string') {
				try {
					list = JSON.parse(m.attachments_json);
				} catch (e) {
					list = [];
				}
			} else if (Array.isArray(m.attachments_json)) {
				list = m.attachments_json;
			}
		}

		if ((!list || !list.length) && m.metadata_json) {
			try {
				var meta = typeof m.metadata_json === 'string' ? JSON.parse(m.metadata_json) : m.metadata_json;
				if (meta && Array.isArray(meta.attachments)) {
					list = meta.attachments;
				}
			} catch (e) {}
		}

		if (!Array.isArray(list) || !list.length) {
			return '';
		}

		var hasImageAttachment = list.some(function (a) {
			return a && (a.type === 'image' || a.type === 'sticker' || (a.payload && a.payload.sticker_id));
		});
		var seenMediaUrls = {};
		list.forEach(function (a) {
			if (!a) return;
			var u = (a.payload && a.payload.url) ? a.payload.url : (a.url || '');
			if (u && (a.type === 'image' || a.type === 'sticker')) {
				seenMediaUrls[u] = true;
			}
		});

		var renderedKeys = {};
		var html = '<div class="ama-chat-attachments">';
		var renderedCount = 0;
		list.forEach(function (att) {
			if (!att) return;
			var type = att.type || 'image';
			var url = (att.payload && att.payload.url) ? att.payload.url : (att.url || '');
			var stickerId = (att.payload && att.payload.sticker_id) ? String(att.payload.sticker_id) : '';

			if (!url && stickerId) {
				var stKey = 'sticker:' + stickerId;
				if (renderedKeys[stKey]) return;
				renderedKeys[stKey] = true;
				renderedCount++;
				html += '<div class="ama-attachment-sticker"><span class="dashicons dashicons-smiley"></span></div>';
				return;
			}

			if (!url) return;

			// Deduplicate identical images/stickers/files (even across different FB CDN query tokens or hosts)
			var cleanPath = String(url).split('#')[0].split('?')[0];
			var pathParts = cleanPath.split('/');
			var baseFile = pathParts.length ? pathParts[pathParts.length - 1] : cleanPath;
			var dedupKey = stickerId ? ('sticker:' + stickerId) : ((type === 'image' || type === 'sticker') && baseFile ? ('img:' + baseFile) : ('url:' + cleanPath));
			if (renderedKeys[dedupKey] || renderedKeys['url:' + cleanPath]) {
				return;
			}
			renderedKeys[dedupKey] = true;
			renderedKeys['url:' + cleanPath] = true;

			var safeUrl = $('<div>').text(url).html();

			if (type === 'image' || type === 'sticker') {
				renderedCount++;
				html += '<div class="ama-attachment-item ama-attachment-image">' +
					'<a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer" title="Click to view full image">' +
					'<img src="' + safeUrl + '" alt="" loading="lazy" />' +
					'</a>' +
					'</div>';
			} else if (type === 'video') {
				renderedCount++;
				html += '<div class="ama-attachment-item ama-attachment-video">' +
					'<video controls preload="metadata"><source src="' + safeUrl + '">Your browser does not support video.</video>' +
					'</div>';
			} else if (type === 'audio') {
				renderedCount++;
				html += '<div class="ama-attachment-item ama-attachment-audio">' +
					'<audio controls preload="metadata" src="' + safeUrl + '"></audio>' +
					'</div>';
			} else {
				// Skip duplicate/fallback file entry when an image/sticker is already rendered in this message
				if (hasImageAttachment || seenMediaUrls[url]) {
					return;
				}
				renderedCount++;
				html += '<div class="ama-attachment-item ama-attachment-file">' +
					'<a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer" class="ama-file-download-btn" aria-label="Attachment">' +
					'<span class="dashicons dashicons-media-default"></span>' +
					'</a>' +
					'</div>';
			}
		});
		html += '</div>';
		return renderedCount > 0 ? html : '';
	}

	var lastThreadSignature = '';

	function parseMessageTimestamp(createdAt) {
		if (!createdAt) return 0;
		var ts = Date.parse(String(createdAt).replace(' ', 'T'));
		return isNaN(ts) ? 0 : ts;
	}

	function sortMessagesChronologically(messages) {
		if (!Array.isArray(messages)) return [];
		return messages.slice().sort(function (a, b) {
			var ta = parseMessageTimestamp(a.created_at);
			var tb = parseMessageTimestamp(b.created_at);
			if (ta !== tb) return ta - tb;
			return (parseInt(a.id || 0, 10)) - (parseInt(b.id || 0, 10));
		});
	}

	function formatMessengerDateLabel(datePart) {
		if (!datePart) return '';
		var parts = datePart.split('-');
		if (parts.length !== 3) return datePart;
		var msgDate = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
		if (isNaN(msgDate.getTime())) return datePart;

		var now = new Date();
		var today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
		var yesterday = new Date(today.getTime() - 86400000);

		if (msgDate.getTime() === today.getTime()) return 'Today';
		if (msgDate.getTime() === yesterday.getTime()) return 'Yesterday';

		return msgDate.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
	}

	function computeThreadSignature(messages) {
		if (!messages || !messages.length) return '0';
		var sorted = sortMessagesChronologically(messages);
		var seenCount = 0;
		var maxId = 0;
		for (var i = 0; i < sorted.length; i++) {
			if (sorted[i].delivery_status === 'seen') seenCount++;
			var mid = parseInt(sorted[i].id || 0, 10);
			if (mid > maxId) maxId = mid;
		}
		var firstId = sorted[0].id || 0;
		var lastId = sorted[sorted.length - 1].id || sorted.length;
		return sorted.length + ':' + firstId + ':' + lastId + ':' + maxId + ':' + seenCount;
	}

	function renderMessages(messages, customerName, forceScrollBottom) {
		var chatBody = document.getElementById('chat-body');
		var wasNearBottom = true;
		if (chatBody && !forceScrollBottom) {
			wasNearBottom = (chatBody.scrollHeight - chatBody.scrollTop - chatBody.clientHeight) < 80;
		}

		var orderedMessages = sortMessagesChronologically(messages);
		lastThreadSignature = computeThreadSignature(orderedMessages);

		var $thread = $('#chat-thread').empty();
		if (!orderedMessages || orderedMessages.length === 0) {
			$thread.html('<p class="text-muted" style="text-align:center;">No messages in this conversation yet.</p>');
			return;
		}

		var defaultCustLabel = (customerName && customerName !== 'Guest' && customerName !== 'Guest Customer') ? customerName : 'Customer';
		var seenOutgoingMids = {};
		var seenOutgoingTexts = {};
		var lastDatePart = '';

		orderedMessages.forEach(function (m) {
			if (m.direction === 'outgoing') {
				var msgMid = m.mid ? String(m.mid).trim() : '';
				if (msgMid && seenOutgoingMids[msgMid]) {
					return;
				}
				if (msgMid) {
					seenOutgoingMids[msgMid] = true;
				}

				var normTxt = m.message_text ? m.message_text.trim() : '';
				var hasAtts = !!(m.attachments && m.attachments.length) || !!m.attachments_json;
				var isRealMetaMid = msgMid && msgMid.indexOf('human_') !== 0 && msgMid.indexOf('ai_') !== 0;

				// Only deduplicate outgoing text when there are no attachments and it's a near-simultaneous echo overlap
				if (normTxt && !hasAtts && normTxt !== '[Attachment sent]') {
					var tsSec = m.created_at ? Math.floor(new Date(m.created_at.replace(' ', 'T')).getTime() / 1000) : 0;
					var prev = seenOutgoingTexts[normTxt];
					if (prev && Math.abs(tsSec - prev.ts) <= 20 && (!isRealMetaMid || !prev.isReal)) {
						return;
					}
					seenOutgoingTexts[normTxt] = { ts: tsSec, isReal: isRealMetaMid };
				}
			}

			var datePart = m.created_at ? String(m.created_at).substr(0, 10) : '';
			if (datePart && datePart !== lastDatePart) {
				lastDatePart = datePart;
				$thread.append('<div class="ama-chat-date-divider"><span>' + $('<div>').text(formatMessengerDateLabel(datePart)).html() + '</span></div>');
			}
			var bubbleClass = 'bubble-incoming';
			var senderLabel = defaultCustLabel;

			if (m.direction === 'outgoing') {
				if (m.sender_type === 'human_agent') {
					bubbleClass = 'bubble-human';
					senderLabel = 'Human Agent';
					if (m.metadata_json) {
						try {
							var metaObj = typeof m.metadata_json === 'string' ? JSON.parse(m.metadata_json) : m.metadata_json;
							if (metaObj && metaObj.source === 'facebook_page_echo') {
								senderLabel = 'Facebook Agent';
							}
						} catch (e) {}
					}
				} else if (m.sender_type === 'system') {
					bubbleClass = 'bubble-system';
					senderLabel = 'System';
				} else {
					bubbleClass = 'bubble-outgoing';
					senderLabel = 'AI Assistant';
				}
			}

			var attachmentsHtml = renderAttachmentsHtml(m);
			var text = m.message_text || '';

			var showText = true;
			if (attachmentsHtml && /^\[(customer sent|attachment|image|photo|media|sticker|file|audio|video)/i.test(text.trim())) {
				showText = false;
			}

			var safeText = showText && text ? $('<div>').text(text).html().replace(/\n/g, '<br>') : '';
			var timeStr = m.created_at ? m.created_at.substr(11, 5) : '';

			var statusHtml = '';
			if (m.direction === 'outgoing' && m.sender_type !== 'system') {
				if (m.delivery_status === 'seen') {
					statusHtml = '<span class="ama-seen-badge is-seen" title="Seen by customer">✓✓ Seen</span>';
				} else {
					statusHtml = '<span class="ama-seen-badge" title="Delivered">✓ Delivered</span>';
				}
			}

			var html = '<div class="chat-bubble ' + bubbleClass + '">' +
				(attachmentsHtml ? attachmentsHtml : '') +
				(safeText ? '<div class="bubble-text">' + safeText + '</div>' : '') +
				'<div class="bubble-meta"><span>' + $('<div>').text(senderLabel).html() + '</span> • <span>' + timeStr + '</span>' + statusHtml + '</div>' +
				'</div>';

			$thread.append(html);
		});

		// Scroll to bottom if initial open or user was already at bottom
		if (currentCustomerTyping) {
			renderCustomerTypingIndicator(true, defaultCustLabel);
		} else if (chatBody && (forceScrollBottom !== false || wasNearBottom)) {
			chatBody.scrollTop = chatBody.scrollHeight;
		}
	}

	var currentCustomerTyping = false;

	function renderCustomerTypingIndicator(isTyping, customerName) {
		currentCustomerTyping = !!isTyping;
		var $thread = $('#chat-thread');
		var $existing = $('#ama-customer-typing-indicator');

		if (!currentCustomerTyping) {
			$existing.remove();
			return;
		}

		var label = (customerName && customerName !== 'Guest' && customerName !== 'Guest Customer') ? customerName : 'Customer';
		if (!$existing.length) {
			var typingHtml = '<div id="ama-customer-typing-indicator" class="chat-bubble bubble-incoming ama-typing-bubble ama-bubble-enter">' +
				'<div class="ama-typing-dots"><span></span><span></span><span></span></div>' +
				'<div class="bubble-meta"><span>' + $('<div>').text(label + ' is typing…').html() + '</span></div>' +
				'</div>';
			$thread.append(typingHtml);
			var chatBody = document.getElementById('chat-body');
			if (chatBody && (chatBody.scrollHeight - chatBody.scrollTop - chatBody.clientHeight) < 120) {
				scrollChatToBottomSmooth(chatBody);
			}
		} else {
			$thread.append($existing);
		}
	}

	// 7. Manual Reply Submit (0ms Optimistic UI + Non-blocking rapid send)
	var pendingOptimisticSends = 0;

	function getLocalNowHHMM() {
		var d = new Date();
		var hh = String(d.getHours()).padStart(2, '0');
		var mm = String(d.getMinutes()).padStart(2, '0');
		return hh + ':' + mm;
	}

	function scrollChatToBottomSmooth(el) {
		if (!el) return;
		if (typeof el.scrollTo === 'function') {
			el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
		} else {
			el.scrollTop = el.scrollHeight;
		}
	}

	function dispatchManualReply(convId, psid, text, $existingBubble) {
		var tempId = 'ama-opt-' + Date.now() + '-' + Math.floor(Math.random() * 10000);
		var $thread = $('#chat-thread');
		var $bubble = $existingBubble;

		if (!$bubble || !$bubble.length) {
			$thread.find('p.text-muted').remove();
			var nowDatePart = new Date().toISOString().slice(0, 10);
			if (!$thread.find('.ama-chat-date-divider').length) {
				$thread.append('<div class="ama-chat-date-divider"><span>Today</span></div>');
			}
			var safeText = $('<div>').text(text).html().replace(/\n/g, '<br>');
			var html = '<div id="' + tempId + '" class="chat-bubble bubble-human is-sending ama-bubble-enter">' +
				'<div class="bubble-text">' + safeText + '</div>' +
				'<div class="bubble-meta"><span>Human Agent</span> • <span class="ama-msg-time">' + getLocalNowHHMM() + '</span><span class="ama-seen-badge is-sending-badge">Sending…</span></div>' +
				'</div>';
			$thread.append(html);
			$bubble = $('#' + tempId);
			scrollChatToBottomSmooth(document.getElementById('chat-body'));
		} else {
			$bubble.removeClass('is-failed').addClass('is-sending');
			$bubble.find('.ama-seen-badge').removeClass('is-failed-badge').addClass('is-sending-badge').text('Sending…');
			$bubble.find('.ama-retry-msg-btn').remove();
		}

		// Immediately update inbox list preview & move active item feel
		$('.conv-row[data-id="' + convId + '"] .ama-inbox-preview').text(text);
		$('.conv-row[data-id="' + convId + '"] .ama-inbox-time').text('Just now');

		pendingOptimisticSends++;

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_send_manual_message',
			nonce: amaAdmin.nonce,
			conversation_id: convId,
			psid: psid,
			message: text
		})
		.done(function (res) {
			if (res.success) {
				$bubble.removeClass('is-sending is-failed');
				$bubble.find('.ama-seen-badge').removeClass('is-sending-badge').text('✓ Delivered');
				lastThreadSignature = '';
				if (typeof updateTakeoverButton === 'function') {
					updateTakeoverButton(1);
				}
			} else {
				var errMsg = (res.data && res.data.message) ? res.data.message : 'Failed';
				$bubble.removeClass('is-sending').addClass('is-failed');
				$bubble.find('.ama-seen-badge').addClass('is-failed-badge').text('Failed');
				$bubble.find('.bubble-meta').append(' <button type="button" class="ama-retry-msg-btn" title="' + $('<div>').text(errMsg).html() + '">Retry</button>');
				$bubble.data('retry-conv', convId).data('retry-psid', psid).data('retry-text', text);
			}
		})
		.fail(function () {
			$bubble.removeClass('is-sending').addClass('is-failed');
			$bubble.find('.ama-seen-badge').addClass('is-failed-badge').text('Failed');
			$bubble.find('.bubble-meta').append(' <button type="button" class="ama-retry-msg-btn">Retry</button>');
			$bubble.data('retry-conv', convId).data('retry-psid', psid).data('retry-text', text);
		})
		.always(function () {
			pendingOptimisticSends = Math.max(0, pendingOptimisticSends - 1);
		});
	}

	$(document).on('click', '.ama-retry-msg-btn', function () {
		var $bubble = $(this).closest('.chat-bubble');
		var convId = $bubble.data('retry-conv');
		var psid = $bubble.data('retry-psid');
		var text = $bubble.data('retry-text');
		if (convId && psid && text) {
			dispatchManualReply(convId, psid, text, $bubble);
		}
	});

	$('#ama-manual-reply-form').on('submit', function (e) {
		e.preventDefault();

		var convId = $('#reply-conv-id').val();
		var psid = $('#reply-psid').val();
		var $ta = $('#reply-text');
		var text = $ta.val().trim();

		if (!text || !convId || !psid) return;

		// Instant 0ms clear & focus so user can type next message immediately
		$ta.val('').css('height', '').trigger('focus');
		dispatchManualReply(convId, psid, text, null);
	});

	// 8. Toggle Takeover Button
	$('#btn-toggle-takeover').on('click', function () {
		var convId = $('#reply-conv-id').val();
		if (!convId) return;

		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_toggle_takeover',
			nonce: amaAdmin.nonce,
			conversation_id: convId,
			takeover_action: 'toggle'
		})
		.done(function (res) {
			if (res.success) {
				updateTakeoverButton(res.data.human_takeover === 1);
				showToastNotice(res.data.message);
			}
		})
		.always(function () {
			$btn.prop('disabled', false);
		});
		});

	// 9. Retry Order Button
	$('.ama-retry-order-btn').on('click', function () {
		var draftId = $(this).data('draft-id');
		var $btn = $(this);

		$btn.prop('disabled', true).text('Retrying...');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_retry_order',
			nonce: amaAdmin.nonce,
			draft_id: draftId
		})
		.done(function (res) {
			if (res.success) {
				showToastNotice(res.data.message);
				setTimeout(function () { location.reload(); }, 800);
			} else {
				showToastNotice(res.data.message || 'Retry failed.', 'error');
				$btn.prop('disabled', false).text('Retry Order');
			}
		})
		.fail(function () {
			showToastNotice('Request failed.', 'error');
			$btn.prop('disabled', false).text('Retry Order');
		});
		});

	// 10. Clear Logs Button
	$('#btn-clear-logs').on('click', function () {
		if (!confirm(amaAdmin.i18n.confirmClear)) return;

		var $btn = $(this);
		$btn.prop('disabled', true);

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_clear_logs',
			nonce: amaAdmin.nonce,
			days: 0
		})
		.done(function (res) {
			showToastNotice(res.data.message || 'Logs cleared.');
			setTimeout(function () { location.reload(); }, 800);
		})
		.always(function () {
			$btn.prop('disabled', false);
		});
		});

	// 11. Log Context Inspector Modal
	$('.ama-view-context-btn').on('click', function () {
		var rawJson = $(this).attr('data-context');
		try {
			var parsed = JSON.parse(rawJson);
			$('#ama-context-payload-pre').text(JSON.stringify(parsed, null, 2));
		} catch (e) {
			$('#ama-context-payload-pre').text(rawJson);
		}
		$('#ama-context-modal').show();
		});

	$('.ama-modal-close, #ama-context-modal').on('click', function (e) {
		if (e.target === this) {
			$('#ama-context-modal').hide();
		}
		});

	// 12. Floating Toast Notification Helper
	function showToastNotice(msg, type) {
		var $toast = $('#ama-toast-notice');
		if (!$toast.length) {
			$toast = $('<div id="ama-toast-notice" class="ama-toast-notice"></div>').appendTo('body');
		}
		var icon = (type === 'error') ? '<span class="dashicons dashicons-warning" style="color:#fecaca;"></span> ' : '<span class="dashicons dashicons-yes-alt" style="color:#a7f3d0;"></span> ';
		$toast.removeClass('toast-success toast-error').addClass(type === 'error' ? 'toast-error' : 'toast-success');
		$toast.html(icon + $('<div>').text(msg).html()).addClass('show');
		setTimeout(function () {
			$toast.removeClass('show');
		}, 3400);
	}

	// 13. Auto open conversation if URL has open_conv param
	var urlParams = new URLSearchParams(window.location.search);
	var autoOpenId = urlParams.get('open_conv');
	if (autoOpenId) {
		setTimeout(function () {
			var $targetBtn = $('.ama-open-chat-btn[data-id="' + autoOpenId + '"]');
			if ($targetBtn.length) {
				$targetBtn.trigger('click');
			}
		}, 350);
	}

	// 14. AI Bot Auto Reply Toggle Handler (Global button, AI settings, Facebook settings)
	function updateAutoReplyUI(isEnabled) {
		var $btn = $('#ama-global-auto-reply-btn');
		var $checkbox = $('#ama-settings-auto-reply-toggle');
		var $fbCheckbox = $('#fb_enable');
		var $badge = $('#ama-auto-reply-status-badge');
		var $text = $('#ama-settings-auto-reply-text');
		var $pill = $('#ama-dashboard-auto-reply-pill');

		if (isEnabled) {
			$btn.removeClass('ama-status-off is-off').addClass('ama-status-on is-on');
			$btn.data('enabled', '1');
			$btn.find('.ama-toggle-text').text($btn.hasClass('ama-live-pill') ? 'AI Live' : 'ON (Active)');

			$checkbox.prop('checked', true);
			$fbCheckbox.prop('checked', true);
			$badge.removeClass('badge-danger').addClass('badge-success').text('Currently Active (ON)');
			$text.text('Auto-Reply ON');

			$pill.removeClass('status-warning').addClass('status-ok');
			$pill.find('.pill-status-text').text('AI Auto Reply: Active (ON)');
		} else {
			$btn.removeClass('ama-status-on is-on').addClass('ama-status-off is-off');
			$btn.data('enabled', '0');
			$btn.find('.ama-toggle-text').text($btn.hasClass('ama-live-pill') ? 'AI Paused' : 'OFF (Paused)');

			$checkbox.prop('checked', false);
			$fbCheckbox.prop('checked', false);
			$badge.removeClass('badge-success').addClass('badge-danger').text('Currently Paused (OFF)');
			$text.text('Auto-Reply OFF');

			$pill.removeClass('status-ok').addClass('status-warning');
			$pill.find('.pill-status-text').text('AI Auto Reply: Paused (OFF)');
		}
	}

	$(document).on('click', '#ama-global-auto-reply-btn', function (e) {
		e.preventDefault();
		var $btn = $(this);
		var current = $btn.data('enabled') == '1';
		var targetState = !current;

		var confirmMsg = targetState
			? 'আপনি কি AI Bot Auto Reply চালু (ON) করতে চান?'
			: 'আপনি কি AI Bot Auto Reply বন্ধ (OFF) করতে চান? বন্ধ করলে কাস্টমারদের মেসেজে অটো-রিপ্লাই যাবে না।';
		if (!window.confirm(confirmMsg)) {
			return;
		}

		$btn.prop('disabled', true).css('opacity', '0.6');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_toggle_auto_reply',
			nonce: amaAdmin.nonce,
			enabled: targetState ? 1 : 0
		})
		.done(function (res) {
			if (res.success) {
				updateAutoReplyUI(res.data.enabled === 1);
				showToastNotice(res.data.message);
			} else {
				showToastNotice(res.data.message || 'Failed to toggle AI Auto-Reply.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Communication error with server.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).css('opacity', '1');
		});
		});

	// AI Settings switch change
	$(document).on('change', '#ama-settings-auto-reply-toggle', function () {
		var isChecked = $(this).is(':checked');
		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_toggle_auto_reply',
			nonce: amaAdmin.nonce,
			enabled: isChecked ? 1 : 0
		})
		.done(function (res) {
			if (res.success) {
				updateAutoReplyUI(res.data.enabled === 1);
				showToastNotice(res.data.message);
			}
		});
		});

	// 15. Modern Shell: Sidebar Collapse, Mobile Menu, Stage Filters, Search, Simulator Drawer
	var $shell = $('#ama-app-shell');
	if ($shell.length && localStorage.getItem('ama_sidebar_collapsed') === '1') {
		$shell.addClass('is-collapsed');
	}

	$('#ama-sidebar-toggle').on('click', function () {
		if (window.innerWidth <= 1024) {
			$shell.removeClass('is-mobile-open');
			return;
		}
		$shell.toggleClass('is-collapsed');
		localStorage.setItem('ama_sidebar_collapsed', $shell.hasClass('is-collapsed') ? '1' : '0');
	});

	// Dashdark X Sidebar Tree Toggle
	$('.ama-nav-tree-toggle').on('click', function () {
		var $tree = $(this).closest('.ama-nav-tree');
		$tree.toggleClass('is-open');
		$(this).attr('aria-expanded', $tree.hasClass('is-open') ? 'true' : 'false');
	});

	// Dark / Light Mode Toggle with Confirmation Modal (persisted in localStorage)
	var pendingThemeMode = null;
	function syncThemeToggleUI() {
		var isLight = document.documentElement.classList.contains('ama-theme-light');
		document.body.classList.toggle('ama-theme-light', isLight);
		var $lbl = $('#ama-theme-toggle-btn .ama-theme-toggle-label');
		if ($lbl.length) {
			$lbl.text(isLight ? 'Dark' : 'Light');
		}
		$('#ama-theme-toggle-btn').attr('aria-pressed', isLight ? 'true' : 'false');
	}
	syncThemeToggleUI();

	function closeThemeModal() {
		pendingThemeMode = null;
		$('#ama-theme-confirm-modal').fadeOut(140);
	}

	$(document).on('click', '#ama-theme-toggle-btn', function () {
		var currentlyLight = document.documentElement.classList.contains('ama-theme-light');
		pendingThemeMode = currentlyLight ? 'dark' : 'light';
		var $modal = $('#ama-theme-confirm-modal');
		if (!$modal.length) {
			document.documentElement.classList.toggle('ama-theme-light', pendingThemeMode === 'light');
			try { localStorage.setItem('ama_theme_mode', pendingThemeMode); } catch (e) {}
			syncThemeToggleUI();
			return;
		}
		$('#ama-theme-modal-icon').html(pendingThemeMode === 'light' ? '&#9728;' : '&#9790;');
		$('#ama-theme-modal-title').text(pendingThemeMode === 'light' ? 'Switch to Light Mode?' : 'Switch to Dark Mode?');
		$('#ama-theme-modal-desc').text(
			pendingThemeMode === 'light'
				? 'Switch the entire dashboard appearance to Light mode? Your preference will be saved.'
				: 'Switch the entire dashboard appearance back to Dark mode? Your preference will be saved.'
		);
		$('#ama-theme-confirm-btn').text(pendingThemeMode === 'light' ? 'Switch to Light' : 'Switch to Dark');
		$modal.css('display', 'flex').hide().fadeIn(150);
	});

	$(document).on('click', '#ama-theme-confirm-btn', function () {
		if (!pendingThemeMode) return;
		var isLight = pendingThemeMode === 'light';
		document.documentElement.classList.toggle('ama-theme-light', isLight);
		try {
			localStorage.setItem('ama_theme_mode', pendingThemeMode);
		} catch (e) {}
		syncThemeToggleUI();
		closeThemeModal();
	});

	$(document).on('click', '#ama-theme-cancel-btn', closeThemeModal);
	$(document).on('click', '#ama-theme-confirm-modal', function (e) {
		if (e.target === this) {
			closeThemeModal();
		}
	});
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('#ama-theme-confirm-modal').is(':visible')) {
			closeThemeModal();
		}
	});

	// Global same-page scroll preservation (prevents jump-to-top on filters, date pickers & pagination)
	(function () {
		var urlParams = new URLSearchParams(window.location.search);
		var currentPage = urlParams.get('page') || '';
		var storageKey = 'ama_scroll_restore';

		// Restore scroll position on same-page reload
		try {
			var savedRaw = sessionStorage.getItem(storageKey);
			if (savedRaw) {
				var saved = JSON.parse(savedRaw);
				sessionStorage.removeItem(storageKey);
				if (saved && saved.page === currentPage && typeof saved.y === 'number' && saved.y > 0) {
					setTimeout(function () {
						window.scrollTo({ top: saved.y, left: 0, behavior: 'auto' });
					}, 20);
				}
			}
		} catch (e) {}

		function saveCurrentScroll() {
			try {
				sessionStorage.setItem(storageKey, JSON.stringify({
					page: currentPage,
					y: window.pageYOffset || document.documentElement.scrollTop || 0
				}));
			} catch (e) {}
		}

		// Save scroll when clicking filter pills, pagination, or same-page links inside canvas
		$(document).on('click', '.ama-canvas-body a[href]', function () {
			var href = $(this).attr('href') || '';
			if (!href || href.charAt(0) === '#' || $(this).attr('target') === '_blank') {
				return;
			}
			try {
				var targetUrl = new URL(href, window.location.origin);
				if (targetUrl.searchParams.get('page') === currentPage) {
					saveCurrentScroll();
				}
			} catch (e) {}
		});

		// Save scroll on GET filter forms inside canvas (e.g., Check Date, Filter)
		$(document).on('submit', '.ama-canvas-body form[method="get"]', function () {
			saveCurrentScroll();
		});
	})();

	// Catalog & AI Train 3-Tab Switcher
	if ($('.ama-studio-tabs').length) {
		function activateStudioTab(tabKey) {
			$('.ama-studio-tab-btn').removeClass('active').attr('aria-selected', 'false');
			$('.ama-studio-tab-btn[data-studio-tab="' + tabKey + '"]').addClass('active').attr('aria-selected', 'true');
			$('.ama-studio-pane').hide();
			$('.ama-studio-pane[data-studio-pane="' + tabKey + '"]').show();
			try { sessionStorage.setItem('ama_studio_tab', tabKey); } catch (e) {}
		}
		var savedStudioTab = null;
		try { savedStudioTab = sessionStorage.getItem('ama_studio_tab'); } catch (e) {}
		if (savedStudioTab && $('.ama-studio-tab-btn[data-studio-tab="' + savedStudioTab + '"]').length) {
			activateStudioTab(savedStudioTab);
		}
		$(document).on('click', '.ama-studio-tab-btn', function () {
			activateStudioTab($(this).data('studio-tab'));
		});
	}

	// Easy Age & Price Builder (Dress Catalog)
	function amaSyncAgePriceSummary() {
		var parts = [];
		$('#ama-age-price-rows .ama-ap-row').each(function () {
			var age = ($(this).find('.ama-ap-age').val() || '').trim();
			var price = ($(this).find('.ama-ap-price').val() || '').trim();
			if (age && price) {
				parts.push(age + ': ' + price);
			} else if (age) {
				parts.push(age);
			} else if (price) {
				parts.push(price);
			}
		});
		if (parts.length) {
			$('#dress_age_price').val(parts.join(', '));
		}
	}

	function amaAddApRow(age, price) {
		var $row = $('<div class="ama-ap-row" style="display:flex; gap:6px; align-items:center;">' +
			'<input type="text" class="ama-ap-age" placeholder="Age/Size (e.g. 3-4Y)" style="flex:1; min-width:0;">' +
			'<input type="number" class="ama-ap-price" placeholder="Price ৳" min="0" style="width:110px;">' +
			'<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-ap-remove" title="Remove row">&times;</button>' +
			'</div>');
		$row.find('.ama-ap-age').val(age || '');
		$row.find('.ama-ap-price').val(price || '');
		$('#ama-age-price-rows').append($row);
	}

	$(document).on('click', '#btn-add-ap-row', function () {
		amaAddApRow('', '');
	});

	$(document).on('click', '.ama-ap-remove', function () {
		if ($('#ama-age-price-rows .ama-ap-row').length > 1) {
			$(this).closest('.ama-ap-row').remove();
		} else {
			$(this).closest('.ama-ap-row').find('input').val('');
		}
		amaSyncAgePriceSummary();
	});

	$(document).on('input change', '.ama-ap-age, .ama-ap-price', amaSyncAgePriceSummary);

	$(document).on('click', '.ama-ap-preset', function () {
		var preset = $(this).data('preset');
		$('#ama-age-price-rows').empty();
		if (preset === 'baby') {
			amaAddApRow('1-2Y', '850');
			amaAddApRow('3-4Y', '950');
			amaAddApRow('5-6Y', '1050');
		} else if (preset === 'kids') {
			amaAddApRow('2-3Y', '900');
			amaAddApRow('4-5Y', '1000');
			amaAddApRow('6-8Y', '1150');
			amaAddApRow('9-10Y', '1250');
		} else {
			amaAddApRow('All Sizes', '950');
		}
		amaSyncAgePriceSummary();
	});

	// Auto-stamp data-label from <th> onto every <td> in .ama-modern-table for compact labeled mobile cards
	$('.ama-modern-table').each(function () {
		var headers = [];
		$(this).find('thead th').each(function () {
			headers.push($(this).text().trim());
		});
		if (!headers.length) return;
		$(this).find('tbody tr').each(function () {
			$(this).find('td').each(function (idx) {
				if (headers[idx] && !$(this).attr('data-label')) {
					$(this).attr('data-label', headers[idx]);
				}
			});
		});
	});

	// Mobile Topbar Search Icon Toggle (shows/hides compact dropdown search bar)
	$(document).on('click', '.ama-app-shell .ama-topbar-search', function (e) {
		if (window.innerWidth > 768) {
			return;
		}
		var $wrap = $(this);
		var $topbar = $wrap.closest('.ama-topbar');
		if ($(e.target).is('input')) {
			return;
		}
		e.preventDefault();
		$topbar.toggleClass('is-mobile-search-open');
		if ($topbar.hasClass('is-mobile-search-open')) {
			setTimeout(function () {
				$wrap.find('input').trigger('focus');
			}, 40);
		}
	});
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape') {
			$('.ama-topbar.is-mobile-search-open').removeClass('is-mobile-search-open');
		}
	});

	// Smooth compacting sticky topbar on scroll (with hysteresis to prevent flicker)
	var $topbar = $('.ama-app-shell .ama-topbar');
	if ($topbar.length) {
		var isCompact = false;
		var ticking = false;
		function updateTopbarCompact() {
			var y = window.pageYOffset || document.documentElement.scrollTop || 0;
			if (!isCompact && y > 48) {
				isCompact = true;
				$topbar.addClass('is-scrolled');
			} else if (isCompact && y < 18) {
				isCompact = false;
				$topbar.removeClass('is-scrolled');
			}
			ticking = false;
		}
		window.addEventListener('scroll', function () {
			if (!ticking) {
				ticking = true;
				window.requestAnimationFrame(updateTopbarCompact);
			}
		}, { passive: true });
		updateTopbarCompact();
	}

	// Dashdark X Sidebar Live Search Filter
	$('#ama-sidebar-search').on('input', function () {
		var q = ($(this).val() || '').toLowerCase().trim();
		$('#ama-sidebar-nav .ama-sidebar-link').each(function () {
			var label = String($(this).data('nav-label') || $(this).text() || '').toLowerCase();
			$(this).toggle(!q || label.indexOf(q) !== -1);
		});
		if (q) {
			$('.ama-nav-tree').addClass('is-open');
		}
	});

	// Dashdark X Trend Chart Interactive Hover Tooltip
	var $tt = $('#dd-chart-tooltip');
	var $chartWrap = $('#dd-trend-chart-wrap');
	if ($tt.length && $chartWrap.length) {
		$chartWrap.on('mouseenter', '.dd-pt-hit', function () {
			var $pt = $(this);
			var html = '<div class="tt-date">' + $('<div>').text($pt.data('label')).html() + '</div>' +
				'<div><span style="color:#CB3CFF;">●</span> Customer: <strong>' + $pt.data('in') + '</strong></div>' +
				'<div><span style="color:#00C2FF;">●</span> AI Replies: <strong>' + $pt.data('ai') + '</strong></div>' +
				'<div><span style="color:#14CA74;">●</span> Orders: <strong>' + $pt.data('ord') + '</strong></div>';
			var rectWrap = $chartWrap[0].getBoundingClientRect();
			var rectPt = this.getBoundingClientRect();
			$tt.html(html).css({
				left: (rectPt.left - rectWrap.left + rectPt.width / 2) + 'px',
				top: (rectPt.top - rectWrap.top) + 'px',
				display: 'block'
			});
		}).on('mouseleave', '.dd-pt-hit', function () {
			$tt.hide();
		});
	}

	$('#ama-mobile-menu-btn').on('click', function () {
		$shell.toggleClass('is-mobile-open');
		});

	$('#ama-sidebar-backdrop').on('click', function () {
		$shell.removeClass('is-mobile-open');
		});

	$('#ama-open-sim-btn').on('click', function () {
		$('#ama-simulator-panel').slideToggle(180);
		$('#sim-message-input').trigger('focus');
		});

	$('#ama-close-sim-btn').on('click', function () {
		$('#ama-simulator-panel').slideUp(180);
		});

	function filterDashboardConversations() {
		var activeStage = $('#ama-stage-filters .ama-pill.active').data('filter') || 'all';
		var searchTerm = ($('#ama-dashboard-search').val() || '').toLowerCase().trim();

		$('#ama-dashboard-conv-table tbody tr.ama-conv-row-item').each(function () {
			var $row = $(this);
			var stage = $row.data('stage');
			var isHuman = String($row.data('human')) === '1';
			var searchHay = String($row.data('search') || '');

			var stageMatch = true;
			if (activeStage === 'HUMAN') {
				stageMatch = isHuman;
			} else if (activeStage !== 'all') {
				stageMatch = (stage === activeStage);
			}

			var searchMatch = !searchTerm || searchHay.indexOf(searchTerm) !== -1;
			$row.toggle(stageMatch && searchMatch);
		});
	}

	$('#ama-stage-filters .ama-pill').on('click', function () {
		$('#ama-stage-filters .ama-pill').removeClass('active');
		$(this).addClass('active');
		filterDashboardConversations();
		});

	$('#ama-dashboard-search').on('input', filterDashboardConversations);

	// 16. Live Inbox Enhancements: Search, Refresh Thread, Quick Replies, Enter-to-Send
	$('#ama-inbox-search').on('input', function () {
		var term = ($(this).val() || '').toLowerCase().trim();
		$('#ama-inbox-items .ama-inbox-item').each(function () {
			var hay = String($(this).data('search') || '');
			$(this).toggle(!term || hay.indexOf(term) !== -1);
		});
		});

	$('#btn-refresh-thread').on('click', function () {
		var convId = $('#reply-conv-id').val();
		var psid = $('#reply-psid').val();
		var name = $('#chat-customer-name').text();
		var isTakeover = $('#btn-toggle-takeover').hasClass('ama-btn-coral');
		if (convId) {
			openConversationThread(convId, psid, name, isTakeover);
		}
		});

	function updateOrderPreviewGrandTotal() {
		var qty = Math.max(1, parseInt($('#op-quantity').val() || '1', 10));
		var unit = parseFloat($('#op-unit-price').val() || '0') || 0;
		var ship = parseFloat($('#op-shipping-cost').val() || '0') || 0;
		$('#op-grand-total').text('৳' + Math.round((qty * unit) + ship));
	}

	$('#op-quantity, #op-unit-price, #op-shipping-cost').on('input change', updateOrderPreviewGrandTotal);

	$('#op-product-id').on('change', function () {
		var p = parseFloat($(this).find('option:selected').data('price') || '0') || 0;
		if (p > 0) {
			$('#op-unit-price').val(p);
			updateOrderPreviewGrandTotal();
		}
	});

	$('#ama-close-order-preview-modal, #btn-cancel-order-preview').on('click', function () {
		$('#ama-chat-order-preview-modal').fadeOut(150);
	});

	$('#btn-analyze-chat-order').on('click', function () {
		var convId = $('#reply-conv-id').val();
		if (!convId) return;

		var $btn = $(this);
		$btn.prop('disabled', true).css('opacity', '0.6');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_analyze_chat_order',
			nonce: amaAdmin.nonce,
			conversation_id: convId
		})
		.done(function (res) {
			if (res.success && res.data && res.data.preview) {
				var p = res.data.preview;
				var prods = Array.isArray(res.data.products) ? res.data.products : [];
				var $sel = $('#op-product-id').empty();
				prods.forEach(function (pr) {
					var $opt = $('<option>').val(pr.id).text(pr.name + ' (৳' + Math.round(pr.price) + ')').data('price', pr.price);
					if (parseInt(pr.id, 10) === parseInt(p.product_id || 0, 10)) {
						$opt.prop('selected', true);
					}
					$sel.append($opt);
				});

				$('#op-conv-id').val(p.conversation_id || convId);
				$('#op-psid').val(p.psid || $('#reply-psid').val() || '');
				$('#op-customer-name').val(p.customer_name || '');
				$('#op-customer-phone').val(p.customer_phone || '');
				$('#op-customer-address').val(p.customer_address || '');
				$('#op-customer-city').val(p.city || 'Dhaka');
				$('#op-quantity').val(p.quantity || 1);
				$('#op-baby-age').val(p.baby_age || '');
				$('#op-customer-color').val(p.customer_color || '');
				$('#op-product-comments').val(p.product_comments || '');
				$('#op-courier-note').val(p.courier_note || '');
				$('#op-private-note').val(p.private_note || '');
				$('#op-design-image').val(p.design_image || '');
				if (p.design_image) {
					$('#op-design-image-thumb').attr('src', p.design_image);
					$('#op-design-image-wrap').show();
				} else {
					$('#op-design-image-wrap').hide();
				}
				$('#op-magic-link-result').hide();
				$('#op-magic-link-url').val('');
				$('#op-unit-price').val(p.unit_price || 0);
				$('#op-shipping-cost').val(p.shipping_cost || 0);
				updateOrderPreviewGrandTotal();

				$('#ama-chat-order-preview-modal').fadeIn(160);
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Could not prepare order preview.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while analyzing chat.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).css('opacity', '1');
		});
		});

	function collectOrderPreviewPayload(actionName) {
		return {
			action: actionName,
			nonce: amaAdmin.nonce,
			conversation_id: $('#op-conv-id').val(),
			psid: $('#op-psid').val(),
			customer_name: $('#op-customer-name').val().trim(),
			customer_phone: $('#op-customer-phone').val().trim(),
			customer_address: $('#op-customer-address').val().trim(),
			city: $('#op-customer-city').val().trim(),
			product_id: $('#op-product-id').val(),
			quantity: $('#op-quantity').val(),
			baby_age: $('#op-baby-age').val().trim(),
			customer_color: $('#op-customer-color').val().trim(),
			product_comments: $('#op-product-comments').val().trim(),
			courier_note: $('#op-courier-note').val().trim(),
			private_note: $('#op-private-note').val().trim(),
			design_image: $('#op-design-image').val().trim(),
			unit_price: $('#op-unit-price').val(),
			shipping_cost: $('#op-shipping-cost').val()
		};
	}

	$('#btn-generate-chat-magic-link').on('click', function () {
		var $btn = $(this);
		if ($btn.prop('disabled')) return;
		var origHtml = $btn.html();
		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update ama-spin-icon"></span> <span>Generating...</span>');

		$.post(amaAdmin.ajaxUrl, collectOrderPreviewPayload('ama_generate_chat_magic_link'))
		.done(function (res) {
			if (res.success && res.data && res.data.magic_url) {
				$('#op-magic-link-url').val(res.data.magic_url);
				$('#op-magic-link-result').slideDown(150);
				showToastNotice(res.data.message || 'Magic Link generated!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to generate Magic Link.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while generating Magic Link.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).html(origHtml);
		});
	});

	$('#btn-copy-op-magic-link').on('click', function () {
		var url = $('#op-magic-link-url').val();
		if (!url) return;
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url);
		} else {
			$('#op-magic-link-url').trigger('select');
			document.execCommand('copy');
		}
		showToastNotice('Magic Link copied!', 'success');
	});

	$('#ama-chat-order-preview-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#btn-confirm-chat-order');
		if ($btn.prop('disabled')) return;
		var origHtml = $btn.html();
		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update ama-spin-icon"></span> <span>Creating Order...</span>');

		$.post(amaAdmin.ajaxUrl, collectOrderPreviewPayload('ama_confirm_chat_order'))
		.done(function (res) {
			if (res.success && res.data) {
				$('#ama-chat-order-preview-modal').fadeOut(150);
				showToastNotice(res.data.message || ('Order #' + res.data.order_id + ' created!'), 'success');
				if (res.data.wc_edit_url) {
					$('#chat-context-strip').append('<span class="ama-ctx-sep">•</span><a href="' + res.data.wc_edit_url + '" target="_blank">Order #' + res.data.order_id + ' &rarr;</a>').show();
				}
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to create order.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while creating order.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).html(origHtml);
		});
	});

	$('#btn-bulk-analyze-chats').on('click', function () {
		var $btn = $(this);
		if ($btn.prop('disabled')) return;
		var origHtml = $btn.html();

		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: ama-spin 0.8s linear infinite;"></span> <span>Analyzing Chats...</span>');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_bulk_analyze_chats',
			nonce: amaAdmin.nonce
		})
		.done(function (res) {
			if (res.success && res.data) {
				showToastNotice(res.data.message || 'Analysis complete!', 'success');
				setTimeout(function () {
					window.location.href = res.data.redirect_url || window.location.href;
				}, 900);
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to analyze chats.', 'error');
				$btn.prop('disabled', false).html(origHtml);
			}
		})
		.fail(function () {
			showToastNotice('Network error while analyzing previous chats.', 'error');
			$btn.prop('disabled', false).html(origHtml);
		});
		});

	$(document).on('click', '.ama-qr-chip', function () {
		var txt = $(this).data('text') || '';
		var $ta = $('#reply-text');
		var cur = $ta.val().trim();
		$ta.val(cur ? (cur + ' ' + txt) : txt).trigger('focus');
		});

	$('#reply-text').on('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
			e.preventDefault();
			$('#ama-manual-reply-form').trigger('submit');
		}
	}).on('input', function () {
		this.style.height = 'auto';
		this.style.height = Math.min(this.scrollHeight, 120) + 'px';
	});

	// 17. Hide / Unhide Topbar Header Info & Inbox List
	var $topbar = $('.ama-topbar');
	var $hideInfoBtn = $('#ama-toggle-header-info');

	function syncHeaderInfoState(isHidden) {
		$topbar.toggleClass('is-compact', isHidden);
		$hideInfoBtn.find('.ama-hide-info-label').text(isHidden ? 'Show' : 'Hide');
		$hideInfoBtn.find('.dashicons')
			.toggleClass('dashicons-visibility', !isHidden)
			.toggleClass('dashicons-hidden', isHidden);
	}

	if ($topbar.length && localStorage.getItem('ama_header_compact') === '1') {
		syncHeaderInfoState(true);
	}

	$hideInfoBtn.on('click', function () {
		var nextState = !$topbar.hasClass('is-compact');
		syncHeaderInfoState(nextState);
		localStorage.setItem('ama_header_compact', nextState ? '1' : '0');
		});

	$('#ama-toggle-inbox-list-btn').on('click', function () {
		var $inboxShell = $('.ama-inbox-shell');
		var isHidden = !$inboxShell.hasClass('is-list-hidden');
		$inboxShell.toggleClass('is-list-hidden', isHidden);
		$(this).find('.ama-list-toggle-label').text(isHidden ? 'Show List' : 'Hide List');
		});

	// 18. Real-Time Live Inbox Polling (Every 4 seconds)
	if ($('#ama-inbox-items').length) {
		var pollCount = 0;
		var isPolling = false;
		var urlQuery = new URLSearchParams(window.location.search);
		var currentFilter = urlQuery.get('filter') || 'all';
		var currentDate = urlQuery.get('date') || '';
		var currentDay = urlQuery.get('day') || (currentDate ? 'custom' : 'today');

		function navigateInboxFilters(dayVal, dateVal) {
			var u = new URL(window.location.href);
			u.searchParams.delete('paged');
			if (dayVal === 'all') {
				u.searchParams.set('day', 'all');
				u.searchParams.delete('date');
			} else if (dayVal && dayVal !== 'custom') {
				u.searchParams.set('day', dayVal);
				u.searchParams.delete('date');
			} else if (dateVal) {
				u.searchParams.set('day', 'custom');
				u.searchParams.set('date', dateVal);
			} else {
				u.searchParams.set('day', 'today');
				u.searchParams.delete('date');
			}
			window.location.href = u.toString();
		}

		$('#ama-inbox-day-filter').on('change', function () {
			var v = $(this).val();
			if (v === 'custom') {
				$('#ama-inbox-date-picker').show().trigger('focus');
			} else {
				$('#ama-inbox-date-picker').hide().val('');
				navigateInboxFilters(v, '');
			}
		});

		$('#ama-inbox-date-picker').on('change', function () {
			var dv = $(this).val();
			if (dv) {
				navigateInboxFilters('custom', dv);
			}
		});

		setInterval(function () {
			if (isPolling || document.hidden) return;
			isPolling = true;
			pollCount++;

			var activeConvId = parseInt($('#reply-conv-id').val() || '0', 10);
			var shouldSyncFb = (activeConvId > 0 && pollCount % 5 === 0) ? 1 : 0;

			$.post(amaAdmin.ajaxUrl, {
				action: 'ama_poll_inbox',
				nonce: amaAdmin.nonce,
				active_conv_id: activeConvId,
				filter: currentFilter,
				day: currentDay,
				date: currentDate,
				sync_fb: shouldSyncFb
			})
			.done(function (res) {
				if (!res.success || !res.data) return;

				// Instantly update filter pill counts & Needs Human blinking indicator
				if (res.data.counts) {
					var cts = res.data.counts;
					$('[data-filter-pill="all"]').text('All (' + (cts.all || 0) + ')');
					$('[data-filter-pill="ai"]').text('AI (' + (cts.ai || 0) + ')');
					$('[data-filter-pill="human"]').text('Human (' + (cts.human || 0) + ')');
					$('[data-filter-pill="pipeline"]').text('Order Pipeline (' + (cts.pipeline || 0) + ')');

					var nhCount = parseInt(cts.needs_human || 0, 10);
					var $nhPill = $('[data-filter-pill="needs_human"]');
					if ($nhPill.length) {
						if (nhCount > 0) {
							$nhPill.addClass('ama-blink-tab');
							if (!$nhPill.find('.ama-blink-dot').length) {
								$nhPill.prepend('<span class="ama-blink-dot" aria-hidden="true"></span> ');
							}
						} else {
							$nhPill.removeClass('ama-blink-tab');
							$nhPill.find('.ama-blink-dot').remove();
						}
						var $lbl = $nhPill.find('.ama-pill-label');
						if ($lbl.length) {
							$lbl.text('Needs Human (' + nhCount + ')');
						} else {
							$nhPill.append('<span class="ama-pill-label">Needs Human (' + nhCount + ')</span>');
						}
					}
				}

				// Instantly update sidebar Live Inbox badge (24h blinking alert) & WP Admin Bar badge
				if (res.data.sidebar) {
					var sbNh = parseInt(res.data.sidebar.needs_human_count || 0, 10);
					var sbConv = parseInt(res.data.sidebar.conv_count || 0, 10);
					var $abBadge = $('#ama-ab-nh-badge');
					if ($abBadge.length) {
						if (sbNh > 0) {
							$abBadge.text(sbNh + '!').addClass('ama-blink-alert').css('display', 'inline-flex');
						} else {
							$abBadge.removeClass('ama-blink-alert').hide();
						}
					}
					var $navLink = $('.ama-sidebar-link[data-nav-key="conversations"]');
					if ($navLink.length) {
						var $sbBadge = $navLink.find('.ama-sidebar-badge');
						if (sbNh > 0) {
							if (!$sbBadge.length) {
								$sbBadge = $('<span class="ama-sidebar-badge"></span>').appendTo($navLink);
							}
							$sbBadge.attr('class', 'ama-sidebar-badge badge-warning ama-blink-alert').text(sbNh + '!');
						} else if (sbConv > 0) {
							if (!$sbBadge.length) {
								$sbBadge = $('<span class="ama-sidebar-badge"></span>').appendTo($navLink);
							}
							$sbBadge.attr('class', 'ama-sidebar-badge badge-neutral').text(String(sbConv));
						} else if ($sbBadge.length) {
							$sbBadge.remove();
						}
					}
				}

				// Update left conversation list (also clear immediately when filtered list becomes empty)
				if (Array.isArray(res.data.conversations)) {
					var searchTerm = ($('#ama-inbox-search').val() || '').toLowerCase().trim();
					var $list = $('#ama-inbox-items').empty();

					if (!res.data.conversations.length) {
						$list.html('<div class="ama-inbox-empty">No conversations found.</div>');
					} else {
						res.data.conversations.forEach(function (c) {
							var initials = (c.customer_name || 'GC').trim().substring(0, 2).toUpperCase();
							var isHuman = parseInt(c.human_takeover, 10) === 1;
							var isActive = (c.id === activeConvId);
							var unreadCount = parseInt(c.unread_count || '0', 10);
							var isUnread = !isActive && unreadCount > 0;
							var searchHay = (c.customer_name + ' ' + c.psid + ' ' + c.last_msg_text).toLowerCase();
							var visibleStyle = (!searchTerm || searchHay.indexOf(searchTerm) !== -1) ? '' : ' style="display:none;"';

							var itemHtml = '<div class="ama-inbox-item conv-row' + (isActive ? ' active-conv-row' : '') + (isUnread ? ' is-unread' : '') + '"' + visibleStyle +
								' data-id="' + c.id + '"' +
								' data-psid="' + $('<div>').text(c.psid).html() + '"' +
								' data-name="' + $('<div>').text(c.customer_name).html() + '"' +
								' data-takeover="' + c.human_takeover + '"' +
								' data-search="' + $('<div>').text(searchHay).html() + '">' +
								'<div class="ama-inbox-avatar"><span>' + $('<div>').text(initials).html() + '</span>' +
								'<span class="ama-mode-dot ' + (isHuman ? 'is-human' : 'is-ai') + '"></span></div>' +
								'<div class="ama-inbox-item-body">' +
								'<div class="ama-inbox-item-top"><strong class="ama-inbox-name">' + $('<div>').text(c.customer_name).html() + '</strong>' +
								'<span class="ama-inbox-time">' + $('<div>').text(c.time_ago).html() + '</span></div>' +
								'<div class="ama-inbox-preview-row">' +
								(c.is_typing
									? '<div class="ama-inbox-preview ama-inbox-typing">Typing…</div>'
									: '<div class="ama-inbox-preview">' + $('<div>').text(c.last_msg_text).html() + '</div>') +
								(isUnread ? '<span class="ama-unread-badge">' + unreadCount + '</span>' : '') +
								'</div>' +
								'<div class="ama-inbox-meta"><span class="ama-tag tag-neutral">' + $('<div>').text(c.current_state).html() + '</span>' +
								(isHuman ? '<span class="ama-tag tag-warning">Human</span>' : '<span class="ama-tag tag-success">AI</span>') +
								'</div></div>' +
								'<button type="button" class="ama-open-chat-btn sr-only" style="display:none;" data-id="' + c.id + '" data-psid="' + $('<div>').text(c.psid).html() + '" data-name="' + $('<div>').text(c.customer_name).html() + '" data-takeover="' + c.human_takeover + '"></button>' +
								'</div>';

							$list.append(itemHtml);
						});
					}
				}

				// Update active thread messages, header state badge & takeover button live
				if (activeConvId > 0 && res.data.active_conv) {
					var ac = res.data.active_conv;
					if (ac.current_state) {
						$('#chat-state-badge').text(String(ac.current_state).replace(/_/g, ' ')).show();
					}
					var acHuman = parseInt(ac.human_takeover, 10) === 1;
					var $toggleBtn = $('#btn-toggle-takeover');
					if ($toggleBtn.length) {
						$toggleBtn.attr('data-takeover', acHuman ? '1' : '0');
						$toggleBtn.text(acHuman ? 'Resume AI Automation' : 'Take Over Chat');
					}
				}

				if (activeConvId > 0 && pendingOptimisticSends === 0 && Array.isArray(res.data.active_messages)) {
					var newSig = computeThreadSignature(res.data.active_messages);
					if (newSig !== lastThreadSignature) {
						var activeName = (res.data.active_conv && res.data.active_conv.customer_name) ? res.data.active_conv.customer_name : $('#chat-customer-name').text();
						if (activeName && activeName !== 'Customer') {
							$('#chat-customer-name').text(activeName);
							$('#chat-customer-avatar').text(activeName.trim().substring(0, 2).toUpperCase());
						}
						renderMessages(res.data.active_messages, activeName, false);
					}
					var typingName = (res.data.active_conv && res.data.active_conv.customer_name) ? res.data.active_conv.customer_name : $('#chat-customer-name').text();
					renderCustomerTypingIndicator(!!(res.data.active_conv && res.data.active_conv.is_typing), typingName);
				}
			})
			.always(function () {
				isPolling = false;
			});
		}, 1500);
	}

	// 19. Dress Catalog (Grouped by Type, Multi-Upload) & Unified AI Instructions Handlers
	var pendingNewDressType = '';

	function closeAddTypeModal() {
		pendingNewDressType = '';
		$('#ama-type-confirm-input').val('');
		$('#ama-submit-add-type-btn').prop('disabled', true);
		$('#ama-add-type-confirm-modal').fadeOut(140);
	}

	$('#btn-add-dress-type').on('click', function () {
		var newType = $('#new_dress_type_input').val().trim();
		if (!newType) {
			showToastNotice('Please enter a dress type name first.', 'error');
			$('#new_dress_type_input').trigger('focus');
			return;
		}
		pendingNewDressType = newType;
		$('#ama-confirm-type-name').text('"' + newType + '"');
		$('#ama-type-confirm-input').val('');
		$('#ama-submit-add-type-btn').prop('disabled', true);
		$('#ama-add-type-confirm-modal').css('display', 'flex').hide().fadeIn(150, function () {
			$('#ama-type-confirm-input').trigger('focus');
		});
	});

	$('#ama-type-confirm-input').on('input', function () {
		var isConfirmed = $(this).val().trim().toUpperCase() === 'CONFIRM';
		$('#ama-submit-add-type-btn').prop('disabled', !isConfirmed);
	});

	$('#ama-close-add-type-modal, #ama-cancel-add-type-btn').on('click', closeAddTypeModal);
	$('#ama-add-type-confirm-modal').on('click', function (e) {
		if (e.target === this) {
			closeAddTypeModal();
		}
	});
	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $('#ama-add-type-confirm-modal').is(':visible')) {
			closeAddTypeModal();
		}
	});

	$('#ama-add-type-confirm-form').on('submit', function (e) {
		e.preventDefault();
		if ($('#ama-type-confirm-input').val().trim().toUpperCase() !== 'CONFIRM' || !pendingNewDressType) {
			return;
		}
		var newType = pendingNewDressType;
		var $submitBtn = $('#ama-submit-add-type-btn');
		$submitBtn.prop('disabled', true);

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_add_dress_type',
			nonce: amaAdmin.nonce,
			dress_type: newType
		})
		.done(function (res) {
			if (res.success && res.data) {
				var safeType = $('<div>').text(res.data.new_type).html();
				if (!$('#dress_type_select option[value="' + safeType + '"]').length) {
					$('#dress_type_select').append('<option value="' + safeType + '">' + safeType + '</option>');
					$('#ama-dress-type-filters').append('<button type="button" class="ama-pill" data-type="' + safeType + '">' + safeType + '</button>');
				}
				$('#dress_type_select').val(res.data.new_type);
				$('#new_dress_type_input').val('');
				closeAddTypeModal();
				showToastNotice(res.data.message || 'Type added!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to add type.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while adding dress type.', 'error');
		})
		.always(function () {
			$submitBtn.prop('disabled', $('#ama-type-confirm-input').val().trim().toUpperCase() !== 'CONFIRM');
		});
	});

	var selectedDressFiles = [];

	function renderDressUploadPreviews() {
		var $grid = $('#dress-preview-grid').empty();
		if (!selectedDressFiles.length) {
			$grid.hide();
			$('#dress-upload-placeholder').show();
			return;
		}
		$('#dress-upload-placeholder').hide();
		$grid.show();

		selectedDressFiles.forEach(function (file, idx) {
			var reader = new FileReader();
			reader.onload = function (ev) {
				var itemHtml = '<div class="ama-upload-preview-item" data-idx="' + idx + '">' +
					'<img src="' + ev.target.result + '" alt="">' +
					'<button type="button" class="ama-preview-remove-btn" data-idx="' + idx + '" title="Remove">&times;</button>' +
					'</div>';
				$grid.append(itemHtml);
			};
			reader.readAsDataURL(file);
		});
	}

	function addDressFilesToQueue(fileList) {
		if (!fileList || !fileList.length) return;
		Array.prototype.forEach.call(fileList, function (file) {
			if (!file.type || file.type.indexOf('image/') !== 0) return;
			var exists = selectedDressFiles.some(function (f) {
				return f.name === file.name && f.size === file.size;
		});
			if (!exists) {
				selectedDressFiles.push(file);
			}
		});
		renderDressUploadPreviews();
	}

	$('#ama-dress-upload-box').on('click', function (e) {
		if ($(e.target).closest('.ama-preview-remove-btn').length) {
			return;
		}
		$('#dress_image_file').trigger('click');
		});

	$('#ama-dress-upload-box').on('dragover dragenter', function (e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).addClass('is-dragover');
	}).on('dragleave drop', function (e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).removeClass('is-dragover');
		if (e.type === 'drop' && e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files) {
			addDressFilesToQueue(e.originalEvent.dataTransfer.files);
		}
		});

	$(document).on('click', '.ama-preview-remove-btn', function (e) {
		e.stopPropagation();
		var idx = parseInt($(this).data('idx'), 10);
		if (!isNaN(idx)) {
			selectedDressFiles.splice(idx, 1);
			renderDressUploadPreviews();
		}
		});

	$('#dress_image_file').on('change', function () {
		addDressFilesToQueue(this.files);
		$(this).val('');
		});

	$(document).on('click', '#ama-dress-type-filters .ama-pill', function () {
		$('#ama-dress-type-filters .ama-pill').removeClass('active');
		$(this).addClass('active');
		var t = $(this).data('type');
		$('#ama-dress-grid .ama-dress-card').each(function () {
			$(this).toggle(t === 'all' || $(this).data('type') === t);
		});
		});

	$('#ama-add-dress-form').on('submit', function (e) {
		e.preventDefault();
		var $form = $(this);
		var $btn = $('#btn-save-dress');
		var $spinner = $('#dress-save-spinner');
		if ($btn.prop('disabled')) return;

		if (!selectedDressFiles.length) {
			showToastNotice('Please upload at least one dress image.', 'error');
			return;
		}

		var fd = new FormData(this);
		if (fd.delete) {
			fd.delete('dress_image_files[]');
		}
		selectedDressFiles.forEach(function (file) {
			fd.append('dress_image_files[]', file);
		});
		fd.append('action', 'ama_save_dress_item');
		fd.append('nonce', amaAdmin.nonce);

		$btn.prop('disabled', true);
		$spinner.addClass('is-active');

		$.ajax({
			url: amaAdmin.ajaxUrl,
			type: 'POST',
			data: fd,
			processData: false,
			contentType: false
		})
		.done(function (res) {
			if (res.success && res.data && Array.isArray(res.data.items)) {
				$('#ama-dress-empty').hide();
				var $grid = $('#ama-dress-grid').show();
				res.data.items.forEach(function (it) {
					var imgHtml = it.image_url
						? '<img src="' + $('<div>').text(it.image_url).html() + '" alt="">'
						: '<div class="ama-dress-no-img"><span class="dashicons dashicons-format-image"></span></div>';
					var dType = it.dress_type || 'Co-ords Set';
					var agePrice = it.age_price_text || '';
					var cardHtml = '<div class="ama-dress-card" data-id="' + $('<div>').text(it.id).html() + '" data-type="' + $('<div>').text(dType).html() + '">' +
						'<div class="ama-dress-thumb">' + imgHtml + '<span class="ama-dress-price-pill">' + $('<div>').text(dType).html() + '</span></div>' +
						'<div class="ama-dress-body"><h4 class="ama-dress-title">' + $('<div>').text(it.name).html() + '</h4>' +
						'<div class="ama-dress-meta" style="margin-bottom:6px;"><span class="ama-tag tag-neutral">🎨 ' + $('<div>').text(it.color).html() + '</span></div>' +
						(agePrice ? '<div class="ama-variant-chip" style="margin-bottom:4px;"><span>' + $('<div>').text(agePrice).html() + '</span></div>' : '') +
						(it.notes ? '<div class="ama-cell-muted" style="margin-top:4px;">' + $('<div>').text(it.notes).html() + '</div>' : '') +
						'<div class="ama-dress-actions" style="gap:8px;">' +
						'<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-edit-dress-btn" data-id="' + $('<div>').text(it.id).html() + '" data-type="' + $('<div>').text(dType).html() + '" data-name="' + $('<div>').text(it.name).html() + '" data-color="' + $('<div>').text(it.color).html() + '" data-age-price="' + $('<div>').text(agePrice).html() + '" data-notes="' + $('<div>').text(it.notes || '').html() + '" data-image="' + $('<div>').text(it.image_url || '').html() + '"><span class="dashicons dashicons-edit"></span> Edit</button>' +
						'<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-delete-dress-btn" data-id="' + $('<div>').text(it.id).html() + '"><span class="dashicons dashicons-trash"></span> Remove</button></div>' +
						'</div></div>';
					$grid.prepend(cardHtml);
		});
				$('#ama-dress-count-tag').text(res.data.count);
				$form[0].reset();
				selectedDressFiles = [];
				renderDressUploadPreviews();
				showToastNotice(res.data.message || 'Design(s) uploaded!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to save design.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while uploading designs.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	$(document).on('click', '.ama-edit-dress-btn', function () {
		var $b = $(this);
		$('#edit_dress_id').val($b.data('id'));
		$('#edit_dress_type').val($b.data('type') || 'Co-ords Set');
		$('#edit_dress_name').val($b.data('name') || '');
		$('#edit_dress_color').val($b.data('color') || '');
		$('#edit_dress_age_price').val($b.data('age-price') || '');
		$('#edit_dress_notes').val($b.data('notes') || '');
		$('#edit_dress_image_file').val('');
		var imgUrl = $b.data('image') || '';
		if (imgUrl) {
			$('#edit_dress_preview').attr('src', imgUrl).show();
		} else {
			$('#edit_dress_preview').hide().attr('src', '');
		}
		$('#ama-edit-dress-modal').fadeIn(150);
	});

	$('#ama-close-edit-dress-modal, #btn-cancel-edit-dress').on('click', function () {
		$('#ama-edit-dress-modal').fadeOut(150);
	});

	$('#edit_dress_image_file').on('change', function () {
		var file = this.files && this.files[0];
		if (file) {
			var reader = new FileReader();
			reader.onload = function (ev) {
				$('#edit_dress_preview').attr('src', ev.target.result).show();
			};
			reader.readAsDataURL(file);
		}
	});

	$('#ama-edit-dress-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#btn-save-edit-dress');
		if ($btn.prop('disabled')) return;
		$btn.prop('disabled', true);

		var fd = new FormData(this);
		fd.append('action', 'ama_update_dress_item');
		fd.append('nonce', amaAdmin.nonce);

		$.ajax({
			url: amaAdmin.ajaxUrl,
			type: 'POST',
			data: fd,
			processData: false,
			contentType: false
		})
		.done(function (res) {
			if (res.success && res.data && res.data.item) {
				var it = res.data.item;
				var dType = it.dress_type || 'Co-ords Set';
				var agePrice = it.age_price_text || '';
				var $card = $('.ama-dress-card[data-id="' + it.id + '"]');
				if ($card.length) {
					$card.attr('data-type', dType).data('type', dType);
					$card.find('.ama-dress-price-pill').text(dType);
					$card.find('.ama-dress-title').text(it.name);
					$card.find('.ama-dress-meta .ama-tag').text('🎨 ' + it.color);
					$card.find('.ama-variant-chip span').text(agePrice);
					if (it.image_url) {
						$card.find('.ama-dress-thumb img').attr('src', it.image_url);
						if (!$card.find('.ama-dress-thumb img').length) {
							$card.find('.ama-dress-no-img').replaceWith('<img src="' + $('<div>').text(it.image_url).html() + '" alt="">');
						}
					}
					var $editBtn = $card.find('.ama-edit-dress-btn');
					$editBtn.data('type', dType).data('name', it.name).data('color', it.color).data('age-price', agePrice).data('notes', it.notes || '').data('image', it.image_url || '');
				}
				$('#ama-edit-dress-modal').fadeOut(150);
				showToastNotice(res.data.message || 'Dress updated!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to update.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while updating.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false);
		});
	});

	$(document).on('click', '.ama-delete-dress-btn', function () {
		var $btn = $(this);
		var itemId = $btn.data('id');
		if (!itemId) return;

		$btn.prop('disabled', true);
		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_delete_dress_item',
			nonce: amaAdmin.nonce,
			item_id: itemId
		})
		.done(function (res) {
			if (res.success) {
				$btn.closest('.ama-dress-card').fadeOut(180, function () {
					$(this).remove();
					if (!$('#ama-dress-grid .ama-dress-card').length) {
						$('#ama-dress-grid').hide();
						$('#ama-dress-empty').show();
					}
		});
				$('#ama-dress-count-tag').text(res.data.count);
				showToastNotice(res.data.message || 'Removed!', 'success');
			} else {
				$btn.prop('disabled', false);
			}
		});
		});

	$('#ama-strict-instructions-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#btn-save-strict');
		var $spinner = $('#strict-save-spinner');
		$btn.prop('disabled', true);
		$spinner.addClass('is-active');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_save_strict_instructions',
			nonce: amaAdmin.nonce,
			strict_instructions: $('#ama_strict_instructions').val()
		})
		.done(function (res) {
			if (res.success) {
				showToastNotice(res.data.message || 'Saved!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to save.', 'error');
			}
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	$('#ama-system-prompt-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#btn-save-system-prompt');
		var $spinner = $('#prompt-save-spinner');
		$btn.prop('disabled', true);
		$spinner.addClass('is-active');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_save_system_prompt',
			nonce: amaAdmin.nonce,
			system_prompt: $('#system_prompt').val()
		})
		.done(function (res) {
			if (res.success) {
				showToastNotice(res.data.message || 'AI Instructions saved!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to save.', 'error');
			}
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	$('#btn-train-ai-brain, #btn-quick-learn-ai').on('click', function () {
		var $btn = $(this);
		var $spinner = $('#brain-save-spinner');
		if ($btn.prop('disabled')) return;
		var origHtml = $btn.html();
		var limit = parseInt($('#ama-brain-limit-select').val() || '500', 10);

		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: ama-spin 0.8s linear infinite;"></span> <span>Learning from ' + limit + ' msgs...</span>');
		$spinner.addClass('is-active');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_train_ai_brain',
			nonce: amaAdmin.nonce,
			limit: limit
		})
		.done(function (res) {
			if (res.success && res.data) {
				if ($('#ama_ai_brain_knowledge').length) {
					$('#ama_ai_brain_knowledge').val(res.data.knowledge || '');
				}
				var statusTxt = 'Learned (' + res.data.count + ' msgs, ' + (res.data.conversations_count || 0) + ' chats)';
				$('#ama-brain-status-tag').removeClass('tag-neutral').addClass('tag-success').text(statusTxt);
				$('#ama-aisettings-brain-badge').removeClass('badge-neutral').addClass('badge-success').text(res.data.count + ' msgs learned');
				showToastNotice(res.data.message || 'AI Brain learned!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Learning failed.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while learning from chat history.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).html(origHtml);
			$spinner.removeClass('is-active');
		});
		});

	$('#ama-auto-learn-toggle').on('change', function () {
		var enabled = $(this).is(':checked') ? 1 : 0;
		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_toggle_auto_learn',
			nonce: amaAdmin.nonce,
			enabled: enabled
		})
		.done(function (res) {
			if (res.success && res.data) {
				showToastNotice(res.data.message || 'Updated!', 'success');
			}
		});
		});

	$('#ama-ai-brain-form').on('submit', function (e) {
		e.preventDefault();
		var $btn = $('#btn-save-ai-brain');
		var $spinner = $('#brain-save-spinner');
		$btn.prop('disabled', true);
		$spinner.addClass('is-active');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_save_ai_brain',
			nonce: amaAdmin.nonce,
			brain_knowledge: $('#ama_ai_brain_knowledge').val()
		})
		.done(function (res) {
			if (res.success) {
				showToastNotice(res.data.message || 'Saved!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to save.', 'error');
			}
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	// 20. Follow-up, Promotional & Custom Broadcast Handlers (with Date Picker Popup)
	$('.ama-campaign-preset').on('click', function () {
		$('.ama-campaign-preset').removeClass('active');
		$(this).addClass('active');
		$('#broadcast_type').val($(this).data('type') || 'custom');
		var presetMsg = $(this).data('msg');
		$('#broadcast_message').val(presetMsg || '').trigger('focus');
		});

	function getSelectedBroadcastDates() {
		var mode = $('#ama-broadcast-date-presets .ama-pill.active').data('mode') || 'all';
		var now = new Date();
		var yyyy = now.getFullYear();
		var mm = String(now.getMonth() + 1).padStart(2, '0');
		var dd = String(now.getDate()).padStart(2, '0');
		var todayStr = yyyy + '-' + mm + '-' + dd;

		var yDate = new Date(now.getTime() - 86400000);
		var yStr = yDate.getFullYear() + '-' + String(yDate.getMonth() + 1).padStart(2, '0') + '-' + String(yDate.getDate()).padStart(2, '0');

		if (mode === 'today') {
			return { from: todayStr, to: todayStr };
		} else if (mode === 'yesterday') {
			return { from: yStr, to: yStr };
		} else if (mode === 'custom') {
			return {
				from: $('#broadcast_date_from').val() || '',
				to: $('#broadcast_date_to').val() || ''
			};
		}
		return { from: '', to: '' };
	}

	function updateBroadcastRecipientPreview() {
		var range = getSelectedBroadcastDates();
		var count = 0;
		$('.ama-non-ordered-row').each(function () {
			var d = String($(this).data('date') || '');
			var ok = true;
			if (range.from && d < range.from) ok = false;
			if (range.to && d > range.to) ok = false;
			if (ok) count++;
		});
		$('#ama-broadcast-target-summary').text('Recipients matching selection: ' + count + ' non-ordered customer(s)');
		return count;
	}

	$('#btn-open-broadcast-modal').on('click', function () {
		var msg = $('#broadcast_message').val().trim();
		if (!msg) {
			showToastNotice('Please enter a message first.', 'error');
			return;
		}
		$('#ama-broadcast-step-2').hide();
		$('#ama-broadcast-step-1').show();
		updateBroadcastRecipientPreview();
		$('#ama-broadcast-date-modal').fadeIn(150);
		});

	$('#btn-broadcast-next-step').on('click', function () {
		var count = updateBroadcastRecipientPreview();
		if (count === 0) {
			showToastNotice('No non-ordered customers found for this date selection.', 'error');
			return;
		}
		var range = getSelectedBroadcastDates();
		var dateLabel = (!range.from && !range.to) ? 'All Dates' : (range.from === range.to ? range.from : (range.from + ' → ' + range.to));
		$('#ama-confirm-date-label').text(dateLabel);
		$('#ama-confirm-count-label').text(count + ' non-ordered customer(s)');
		$('#ama-confirm-msg-preview').text($('#broadcast_message').val().trim());
		$('#ama-broadcast-step-1').hide();
		$('#ama-broadcast-step-2').fadeIn(150);
		});

	$('#btn-broadcast-back').on('click', function () {
		$('#ama-broadcast-step-2').hide();
		$('#ama-broadcast-step-1').fadeIn(150);
		});

	$('#ama-close-broadcast-modal, #btn-cancel-broadcast-modal').on('click', function () {
		$('#ama-broadcast-date-modal').fadeOut(150);
		});

	$('.ama-date-preset').on('click', function () {
		$('.ama-date-preset').removeClass('active');
		$(this).addClass('active');
		var mode = $(this).data('mode');
		$('#ama-broadcast-custom-dates').toggle(mode === 'custom');
		updateBroadcastRecipientPreview();
		});

	$('#broadcast_date_from, #broadcast_date_to').on('change', function () {
		$('.ama-date-quick-chip').removeClass('active');
		updateBroadcastRecipientPreview();
		});

	$('.ama-date-quick-chip').on('click', function () {
		$('.ama-date-quick-chip').removeClass('active');
		$(this).addClass('active');
		var days = parseInt($(this).data('days') || '7', 10);
		var now = new Date();
		var from = new Date(now.getTime() - (days - 1) * 86400000);

		var toStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
		var fromStr = from.getFullYear() + '-' + String(from.getMonth() + 1).padStart(2, '0') + '-' + String(from.getDate()).padStart(2, '0');

		$('#broadcast_date_from').val(fromStr);
		$('#broadcast_date_to').val(toStr);
		updateBroadcastRecipientPreview();
		});

	$('#btn-confirm-send-broadcast').on('click', function () {
		var $btn = $(this);
		var $spinner = $('#broadcast-spinner');
		var $resBox = $('#ama-broadcast-result');
		var msg = $('#broadcast_message').val().trim();
		if (!msg || $btn.prop('disabled')) return;

		var range = getSelectedBroadcastDates();
		$btn.prop('disabled', true);
		$spinner.addClass('is-active');
		$resBox.hide().empty();

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_send_broadcast',
			nonce: amaAdmin.nonce,
			campaign_type: $('#broadcast_type').val(),
			message: msg,
			date_from: range.from,
			date_to: range.to
		})
		.done(function (res) {
			$('#ama-broadcast-date-modal').fadeOut(150);
			$resBox.show();
			if (res.success && res.data) {
				$resBox.html('<div class="ama-alert-strip is-healthy"><strong>' + $('<div>').text(res.data.message).html() + '</strong></div>');
				showToastNotice(res.data.message || 'Broadcast sent!', 'success');
			} else {
				var errMsg = (res.data && res.data.message) ? res.data.message : 'Failed to send broadcast.';
				$resBox.html('<div class="ama-alert-strip is-warning"><strong>' + $('<div>').text(errMsg).html() + '</strong></div>');
				showToastNotice(errMsg, 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error while sending broadcast.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.removeClass('is-active');
		});
		});

	// 21. Global Live Bubble & Banner Notifications with Web Audio Sound
	var amaAudioCtx = null;
	function playNotificationChime() {
		if (parseInt(amaAdmin.notificationSound, 10) !== 1) return;
		try {
			var AudioCtx = window.AudioContext || window.webkitAudioContext;
			if (!AudioCtx) return;
			if (!amaAudioCtx) amaAudioCtx = new AudioCtx();
			if (amaAudioCtx.state === 'suspended') {
				amaAudioCtx.resume();
			}
			var now = amaAudioCtx.currentTime;
			[1046.5, 1318.5].forEach(function (freq, idx) {
				var osc = amaAudioCtx.createOscillator();
				var gain = amaAudioCtx.createGain();
				osc.type = 'sine';
				osc.frequency.setValueAtTime(freq, now + idx * 0.11);
				gain.gain.setValueAtTime(0.001, now + idx * 0.11);
				gain.gain.exponentialRampToValueAtTime(0.14, now + idx * 0.11 + 0.02);
				gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.11 + 0.22);
				osc.connect(gain);
				gain.connect(amaAudioCtx.destination);
				osc.start(now + idx * 0.11);
				osc.stop(now + idx * 0.11 + 0.23);
		});
		} catch (e) {}
	}

	$(document).one('click keydown touchstart', function () {
		try {
			var AudioCtx = window.AudioContext || window.webkitAudioContext;
			if (AudioCtx && !amaAudioCtx) amaAudioCtx = new AudioCtx();
		} catch (e) {}
		});

	$('#btn-test-notif-sound').on('click', function () {
		var prev = amaAdmin.notificationSound;
		amaAdmin.notificationSound = 1;
		playNotificationChime();
		amaAdmin.notificationSound = prev;
		});

	$('#enable_notifications').on('change', function () {
		amaAdmin.notificationsEnabled = $(this).is(':checked') ? 1 : 0;
		});

	$('#enable_notification_sound').on('change', function () {
		amaAdmin.notificationSound = $(this).is(':checked') ? 1 : 0;
		});

	$('#ama-banner-close').on('click', function () {
		$('#ama-live-banner').removeClass('is-visible');
		});

	if ($('#ama-live-bubble').length) {
		var lastSeenMsgId = parseInt(localStorage.getItem('ama_last_notified_msg_id') || '0', 10);
		var bannerHideTimer = null;
		var isCheckingNotif = false;

		function checkGlobalNewMessages(isInitial) {
			if (isCheckingNotif) return;
			isCheckingNotif = true;

			$.post(amaAdmin.ajaxUrl, {
				action: 'ama_check_new_messages',
				nonce: amaAdmin.nonce
			})
			.done(function (res) {
				if (!res.success || !res.data) return;

				var unreadTotal = parseInt(res.data.unread_total || '0', 10);
				if (unreadTotal > 0) {
					$('#ama-live-bubble-count').text(unreadTotal).show();
				} else {
					$('#ama-live-bubble-count').text('0').hide();
				}

				if (res.data.latest && res.data.latest.id) {
					var latest = res.data.latest;
					if (latest.conv_id) {
						$('#ama-live-bubble')
							.attr('data-conv-id', latest.conv_id)
							.attr('data-name', latest.customer_name)
							.data('conv-id', latest.conv_id)
							.data('name', latest.customer_name);
					}
					if (isInitial && lastSeenMsgId === 0) {
						lastSeenMsgId = latest.id;
						localStorage.setItem('ama_last_notified_msg_id', String(latest.id));
					} else if (latest.id > lastSeenMsgId) {
						lastSeenMsgId = latest.id;
						localStorage.setItem('ama_last_notified_msg_id', String(latest.id));

						if (parseInt(amaAdmin.notificationsEnabled, 10) === 1) {
							$('#ama-banner-name').text(latest.customer_name);
							$('#ama-banner-text').text(latest.message_text || 'New incoming message');
							$('#ama-banner-open-link').attr('href', latest.conv_url || amaAdmin.inboxUrl);
							$('#ama-live-bubble').addClass('is-ringing');
							setTimeout(function () { $('#ama-live-bubble').removeClass('is-ringing'); }, 2200);

							$('#ama-live-banner').css('display', 'flex').addClass('is-visible');
							playNotificationChime();

							// Auto-open Facebook-style sliding mini chat window (max 4 windows) anywhere on site
							if (latest.conversation_id) {
								openDockChatWindow(latest.conversation_id, latest.customer_name || 'Customer', latest.psid || '');
							}

							clearTimeout(bannerHideTimer);
							bannerHideTimer = setTimeout(function () {
								$('#ama-live-banner').removeClass('is-visible');
							}, 6500);
						}
					}
				}
			})
			.always(function () {
				isCheckingNotif = false;
		});
		}

		checkGlobalNewMessages(true);
		setInterval(function () {
			if (!document.hidden) {
				checkGlobalNewMessages(false);
			}
		}, 5000);
	}

	// 22. One-Click Mark All Messages as Read (with Confirmation Popup)
	$('#btn-open-mark-all-read').on('click', function () {
		$('#ama-mark-all-read-modal').fadeIn(150);
		});

	$('#ama-close-read-all-modal, #btn-cancel-read-all').on('click', function () {
		$('#ama-mark-all-read-modal').fadeOut(150);
		});

	$('#btn-confirm-mark-all-read').on('click', function () {
		var $btn = $(this);
		if ($btn.prop('disabled')) return;
		$btn.prop('disabled', true);

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_mark_all_read',
			nonce: amaAdmin.nonce
		})
		.done(function (res) {
			$('#ama-mark-all-read-modal').fadeOut(150);
			if (res.success) {
				$('.ama-inbox-item.is-unread').removeClass('is-unread');
				$('.ama-unread-badge').remove();
				$('.ama-blink-tab').removeClass('ama-blink-tab').find('.ama-blink-dot').remove();
				$('.ama-sidebar-badge').remove();
				$('#ama-live-bubble-count').text('0').hide();
				$('#ama-live-banner').removeClass('is-visible');
				showToastNotice(res.data.message || 'All messages & Needs Human alerts cleared locally!', 'success');
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to mark as read.', 'error');
			}
		})
		.fail(function () {
			showToastNotice('Network error.', 'error');
		})
		.always(function () {
			$btn.prop('disabled', false);
		});
		});

	// 23. Facebook Desktop-Style Multi-Window Chat Dock (Up to 4 Simultaneous Windows)
	var MAX_DOCK_WINDOWS = 4;
	var $chatDock = $('#ama-chat-dock');
	if (!$chatDock.length) {
		$chatDock = $('<div id="ama-chat-dock" class="ama-chat-dock" aria-label="Active Chat Windows"></div>').appendTo('body');
	}

	function escapeDockHtml(str) {
		return $('<div>').text(str || '').html();
	}

	function buildDockMsgHtml(m) {
		var cls = 'mini-in';
		if (m.direction === 'outgoing') {
			if (m.sender_type === 'system') {
				cls = 'mini-system';
			} else if (m.sender_type === 'human_agent') {
				cls = 'mini-human';
			} else {
				cls = 'mini-out';
			}
		}

		var attachmentsHtml = renderAttachmentsHtml(m);
		var rawTxt = (m.message_text || '').trim();
		var showText = true;
		if (attachmentsHtml && /^\[(customer sent|attachment|image|photo|media|sticker|file|audio|video)/i.test(rawTxt)) {
			showText = false;
		}
		var textHtml = showText && rawTxt ? escapeDockHtml(rawTxt).replace(/\n/g, '<br>') : '';
		var extraClass = (attachmentsHtml && !textHtml) ? ' has-media-only' : '';
		if (!attachmentsHtml && !textHtml) {
			return '';
		}
		return '<div class="ama-mini-msg ' + cls + extraClass + '">' + attachmentsHtml + textHtml + '</div>';
	}

	function renderDockSlice($win, preserveScroll) {
		var allMsgs = $win.data('all-msgs') || [];
		var visibleCount = parseInt($win.data('visible-count') || '25', 10);
		var $thread = $win.find('.ama-dock-thread');
		var bodyEl = $win.find('.ama-dock-body')[0];
		var prevScrollHeight = bodyEl ? bodyEl.scrollHeight : 0;
		var prevScrollTop = bodyEl ? bodyEl.scrollTop : 0;

		var startIdx = Math.max(0, allMsgs.length - visibleCount);
		var slice = allMsgs.slice(startIdx);
		$thread.empty();

		if (!allMsgs.length) {
			$thread.append('<div class="ama-cell-muted" style="text-align:center; padding:18px; font-size:12px;">No messages yet.</div>');
			return;
		}
		if (startIdx > 0) {
			$thread.append('<div class="ama-dock-older-hint">Scroll up to load earlier messages (' + startIdx + ' more)</div>');
		}
		slice.forEach(function (m) {
			var h = buildDockMsgHtml(m);
			if (h) $thread.append(h);
		});

		if (bodyEl) {
			if (preserveScroll) {
				bodyEl.scrollTop = (bodyEl.scrollHeight - prevScrollHeight) + prevScrollTop;
			} else {
				bodyEl.scrollTop = bodyEl.scrollHeight;
				// Re-scroll cleanly after any attachment images finish decoding
				$thread.find('img').on('load', function () {
					if (bodyEl) {
						bodyEl.scrollTop = bodyEl.scrollHeight;
					}
				});
			}
		}
	}

	function loadDockWindowMessages($win, convId) {
		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_get_conversation_messages',
			nonce: amaAdmin.nonce,
			conversation_id: convId
		})
		.done(function (res) {
			if (!res.success || !res.data) return;
			var conv = res.data.conversation || {};
			var cname = conv.customer_name || $win.data('name') || 'Customer';
			$win.data('psid', conv.psid || $win.data('psid') || '');
			$win.data('name', cname);
			$win.find('.ama-dock-name').text(cname).attr('title', cname);
			$win.find('.ama-dock-avatar').text(cname.trim().substring(0, 2).toUpperCase());
			$win.find('.ama-dock-full-link').attr('href', amaAdmin.inboxUrl + '&open_conv=' + convId);

			var allMsgs = sortMessagesChronologically(res.data.messages || []);
			$win.data('all-msgs', allMsgs);
			if (!$win.data('visible-count')) {
				$win.data('visible-count', 25);
			}
			renderDockSlice($win, false);
		});
	}

	function openDockChatWindow(convId, customerName, psid) {
		if (!convId) return;
		var key = String(convId);
		var $existing = $chatDock.find('.ama-dock-win[data-conv-id="' + key + '"]');
		if ($existing.length) {
			$existing.removeClass('is-minimized');
			$chatDock.prepend($existing);
			loadDockWindowMessages($existing, convId);
			return;
		}

		// Enforce FIFO limit of 4 simultaneous windows (drop oldest window cleanly)
		var $allWins = $chatDock.find('.ama-dock-win');
		if ($allWins.length >= MAX_DOCK_WINDOWS) {
			$allWins.last().fadeOut(140, function () { $(this).remove(); });
		}

		var safeName = escapeDockHtml(customerName || 'Customer');
		var initials = escapeDockHtml((customerName || 'CU').trim().substring(0, 2).toUpperCase());
		var $win = $(
			'<div class="ama-dock-win ama-bubble-enter" data-conv-id="' + escapeDockHtml(key) + '" data-psid="' + escapeDockHtml(psid || '') + '" data-name="' + safeName + '">' +
				'<div class="ama-dock-header">' +
					'<div class="ama-dock-user">' +
						'<span class="ama-dock-avatar">' + initials + '</span>' +
						'<div class="ama-dock-title-wrap">' +
							'<div class="ama-dock-name" title="' + safeName + '">' + safeName + '</div>' +
							'<div class="ama-dock-sub">Messenger</div>' +
						'</div>' +
					'</div>' +
					'<div class="ama-dock-actions">' +
						'<a class="ama-mini-icon-btn ama-dock-full-link" href="' + escapeDockHtml(amaAdmin.inboxUrl + '&open_conv=' + key) + '" title="Open in Full Inbox"><span class="dashicons dashicons-external"></span></a>' +
						'<button type="button" class="ama-mini-icon-btn ama-dock-min-btn" title="Minimize">&minus;</button>' +
						'<button type="button" class="ama-mini-icon-btn ama-dock-close-btn" title="Close">&times;</button>' +
					'</div>' +
				'</div>' +
				'<div class="ama-dock-body"><div class="ama-dock-thread"><div class="ama-cell-muted" style="text-align:center; padding:18px; font-size:12px;">Loading...</div></div></div>' +
				'<form class="ama-dock-composer">' +
					'<input type="text" class="ama-dock-input" placeholder="Write a reply..." autocomplete="off">' +
					'<button type="submit" class="ama-btn ama-btn-coral ama-btn-xs ama-dock-send-btn" title="Send"><span class="dashicons dashicons-arrow-right-alt"></span></button>' +
				'</form>' +
			'</div>'
		);

		$chatDock.prepend($win);
		$win.find('.ama-dock-body').on('scroll', function () {
			if (this.scrollTop <= 24) {
				var allMsgs = $win.data('all-msgs') || [];
				var vis = parseInt($win.data('visible-count') || '25', 10);
				if (allMsgs.length > vis) {
					$win.data('visible-count', vis + 20);
					renderDockSlice($win, true);
				}
			}
		});
		loadDockWindowMessages($win, convId);
	}

	$(document).on('click', '.ama-dock-min-btn', function (e) {
		e.stopPropagation();
		$(this).closest('.ama-dock-win').toggleClass('is-minimized');
	});

	$(document).on('click', '.ama-dock-header', function (e) {
		if ($(e.target).closest('a, button').length) return;
		var $win = $(this).closest('.ama-dock-win');
		if ($win.hasClass('is-minimized')) {
			$win.removeClass('is-minimized');
		}
	});

	$(document).on('click', '.ama-dock-close-btn', function (e) {
		e.stopPropagation();
		$(this).closest('.ama-dock-win').fadeOut(140, function () { $(this).remove(); });
	});

	$(document).on('submit', '.ama-dock-composer', function (e) {
		e.preventDefault();
		var $win = $(this).closest('.ama-dock-win');
		var convId = $win.data('conv-id');
		var psid = $win.data('psid');
		var $input = $(this).find('.ama-dock-input');
		var text = ($input.val() || '').trim();
		if (!text || !convId || !psid) return;

		$input.val('').trigger('focus');
		var safeTxt = escapeDockHtml(text).replace(/\n/g, '<br>');
		var $msgEl = $('<div class="ama-mini-msg mini-out is-sending ama-bubble-enter">' + safeTxt + '</div>');
		$win.find('.ama-dock-thread').append($msgEl);
		var bodyEl = $win.find('.ama-dock-body')[0];
		if (bodyEl) bodyEl.scrollTop = bodyEl.scrollHeight;

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_send_manual_message',
			nonce: amaAdmin.nonce,
			conversation_id: convId,
			psid: psid,
			message: text
		})
		.done(function (res) {
			if (res.success) {
				$msgEl.removeClass('is-sending');
			} else {
				$msgEl.removeClass('is-sending').addClass('is-failed');
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to send.', 'error');
			}
		})
		.fail(function () {
			$msgEl.removeClass('is-sending').addClass('is-failed');
			showToastNotice('Network error while sending.', 'error');
		});
	});

	$('#ama-live-bubble').on('click', function () {
		var convId = $(this).data('conv-id') || $(this).attr('data-conv-id');
		var cname = $(this).data('name') || $(this).attr('data-name') || 'Customer';
		var psid = $(this).data('psid') || $(this).attr('data-psid') || '';
		if (convId) {
			openDockChatWindow(convId, cname, psid);
		} else {
			window.location.href = amaAdmin.inboxUrl;
		}
	});

	function loadMiniChat(convId) {
		openDockChatWindow(convId, 'Customer', '');
	}

	$('#ama-mini-close-btn').on('click', function () {
		$('#ama-mini-chat-popup').fadeOut(140);
		});

	$('#ama-mini-reply-input').on('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
			e.preventDefault();
			$('#ama-mini-reply-form').trigger('submit');
		}
	});

	$('#ama-mini-reply-form').on('submit', function (e) {
		e.preventDefault();
		var convId = $('#ama-live-bubble').data('conv-id') || $('#ama-live-bubble').attr('data-conv-id');
		var psid = $('#ama-live-bubble').data('psid') || $('#ama-live-bubble').attr('data-psid');
		var $input = $('#ama-mini-reply-input');
		var text = $input.val().trim();
		if (!text || !convId || !psid) return;

		// Instant 0ms Optimistic UI
		$input.val('').trigger('focus');
		var safeTxt = $('<div>').text(text).html().replace(/\n/g, '<br>');
		var $miniMsg = $('<div class="ama-mini-msg mini-out is-sending ama-bubble-enter">' + safeTxt + '</div>');
		$('#ama-mini-chat-thread').append($miniMsg);
		scrollChatToBottomSmooth(document.getElementById('ama-mini-chat-body'));

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_send_manual_message',
			nonce: amaAdmin.nonce,
			conversation_id: convId,
			psid: psid,
			message: text
		})
		.done(function (res) {
			if (res.success) {
				$miniMsg.removeClass('is-sending');
			} else {
				$miniMsg.removeClass('is-sending').addClass('is-failed');
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Failed to send.', 'error');
			}
		})
		.fail(function () {
			$miniMsg.removeClass('is-sending').addClass('is-failed');
			showToastNotice('Network error while sending.', 'error');
		});
		});
		
	// 24. Sync WooCommerce Products into AI Dress Catalog
	$('#btn-sync-wc-catalog').on('click', function () {
		var $btn = $(this);
		if ($btn.prop('disabled')) return;
		var origHtml = $btn.html();

		$btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation: ama-spin 0.8s linear infinite;"></span> <span>Syncing WooCommerce...</span>');

		$.post(amaAdmin.ajaxUrl, {
			action: 'ama_sync_wc_catalog',
			nonce: amaAdmin.nonce
		})
		.done(function (res) {
			if (res.success && res.data) {
				showToastNotice(res.data.message || 'WooCommerce synced!', 'success');
				setTimeout(function () {
					window.location.reload();
				}, 800);
			} else {
				showToastNotice((res.data && res.data.message) ? res.data.message : 'Sync failed.', 'error');
				$btn.prop('disabled', false).html(origHtml);
			}
		})
		.fail(function () {
			showToastNotice('Network error during WooCommerce sync.', 'error');
			$btn.prop('disabled', false).html(origHtml);
		});
	});

});

