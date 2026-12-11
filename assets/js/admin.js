/**
 * Khattat (خطاط) Admin Application — Modular Vanilla JS Controller
 * Developed by A&S Software Development Team (https://dev.aandsglobal.com)
 * Official Repository: https://github.com/aandsdev/khattat
 *
 * Implements all 11 management sections, Inline Live Preview, Separate Frontend Draft Preview,
 * Google Fonts CSS2 installer, Binary-Validated Font Uploader, Smart Font Extractor UI,
 * Variable Font Axes controls, Responsive Tiers, and Smart Font Deletion.
 */
(function () {
	'use strict';

	if (typeof window.KhattatData === 'undefined') {
		return;
	}

	const API_ROOT = window.KhattatData.restUrl;
	const NONCE = window.KhattatData.nonce;
	const T = window.KhattatData.i18n || {};

	const app = {
		activeTab: 'dashboard',
		typoGroup: 'general',
		activeTier: 'default',
		openAccordion: 'body',
		dirty: false,
		previewChannel: typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('khattat_live_preview') : null,
		draftSyncTimer: null,
		loadedGooglePreviews: {},

		state: JSON.parse(JSON.stringify(window.KhattatData.state)),

		// Filter states
		libFilter: { source: '', family: '', weight: '', style: '', format: '', search: '' },
		gfFilter: { query: '', subset: 'all', items: (window.KhattatData.state && window.KhattatData.state.google_initial) || [] },
		extractor: {
			mode: 'page_url',
			url: '',
			loading: false,
			report: null,
			activeSubTab: 'used',
			selected: {},
			methods: {}
		}
	};

	/* --------------------------------------------------------------------------
	 * Safe Escaping & REST Helpers
	 * -------------------------------------------------------------------------- */
	function esc(val) {
		if (val === null || val === undefined) return '';
		return String(val)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function formatBytes(bytes) {
		const b = Number(bytes) || 0;
		if (b <= 0) return '0 B';
		if (b < 1024) return b + ' B';
		if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
		return (b / 1048576).toFixed(2) + ' MB';
	}

	async function apiFetch(endpoint, options = {}) {
		const headers = Object.assign({ 'X-WP-Nonce': NONCE }, options.headers || {});
		let body = options.body;

		if (body && !(body instanceof FormData) && typeof body === 'object') {
			headers['Content-Type'] = 'application/json';
			body = JSON.stringify(body);
		}

		const response = await fetch(API_ROOT + endpoint, {
			method: options.method || 'GET',
			headers: headers,
			body: body,
			credentials: 'same-origin'
		});

		let data = null;
		try {
			data = await response.json();
		} catch (e) {
			throw new Error(T.error_network || 'Network error');
		}

		if (!response.ok) {
			const msg = (data && data.message) ? data.message : (T.error_network || 'Request failed');
			throw new Error(msg);
		}
		return data;
	}

	function notify(message, type = 'success') {
		const area = document.getElementById('khattat-notice-area');
		if (!area) return;

		const el = document.createElement('div');
		el.className = 'khattat-notice is-' + type;
		el.innerHTML = '<span>' + esc(message) + '</span><button type="button" class="button-link">&times;</button>';
		el.querySelector('button').addEventListener('click', function () {
			el.remove();
		});
		area.prepend(el);

		setTimeout(function () {
			if (el.parentNode) el.remove();
		}, 6500);
	}

	function markDirty(isDirty) {
		app.dirty = Boolean(isDirty);
		const pill = document.getElementById('khattat-dirty-indicator');
		if (pill) {
			pill.hidden = !app.dirty;
		}
		updateInlinePreviewStyles();
		scheduleDraftBroadcast();
	}

	function scheduleDraftBroadcast() {
		if (!app.previewChannel || !app.dirty) return;
		clearTimeout(app.draftSyncTimer);
		app.draftSyncTimer = setTimeout(async function () {
			try {
				const res = await apiFetch('/preview/draft', {
					method: 'POST',
					body: { settings: app.state.settings }
				});
				if (res && res.preview_url) {
					app.state.preview_url = res.preview_url;
				}
				app.previewChannel.postMessage({ type: 'draft_updated', ts: Date.now() });
			} catch (e) {
				// Silent background draft sync
			}
		}, 650);
	}

	function getSampleText() {
		const s = app.state.settings.general || {};
		return app.state.is_rtl
			? (s.preview_sample_fa || 'خطاط؛ هنر مدیریت تایپوگرافی و زیبایی نوشتار در وب فارسی (۱۲۳۴۵۶۷۸۹۰)')
			: (s.preview_sample_en || 'Khattat crafts clean, responsive typography across your WordPress site.');
	}

	function findFamilyByName(name) {
		if (!name) return null;
		const target = String(name).trim().toLowerCase();
		return (app.state.fonts || []).find(function (f) {
			return String(f.family_name).trim().toLowerCase() === target;
		}) || null;
	}

	/* --------------------------------------------------------------------------
	 * Scoped Admin Font-Face & Inline Preview CSS Engine
	 * (Strictly scoped to .khattat-preview-box & .khattat-preview-surface!)
	 * -------------------------------------------------------------------------- */
	function refreshAdminFontFaces() {
		const styleEl = document.getElementById('khattat-preview-fontfaces');
		if (!styleEl) return;

		const rules = [];
		(app.state.fonts || []).forEach(function (fam) {
			if (fam.source === 'google' && fam.hosting_mode === 'remote' && fam.remote_css_url) {
				ensureExternalStylesheet('khattat-gf-lib-' + fam.id, fam.remote_css_url);
				return;
			}
			(fam.variants || []).forEach(function (v) {
				if (!v.file_url || v.font_format === 'css2') return;
				const fmt = v.font_format === 'ttf' ? 'truetype' : v.font_format;
				let block = "@font-face { font-family: '" + fam.family_name.replace(/'/g, '') + "'; ";
				block += 'font-weight: ' + v.font_weight + '; ';
				block += 'font-style: ' + v.font_style + '; font-display: swap; ';
				block += "src: url('" + encodeURI(v.file_url) + "') format('" + fmt + "');";
				if (v.unicode_range) {
					block += ' unicode-range: ' + v.unicode_range + ';';
				}
				block += ' }';
				rules.push(block);
			});
		});

		styleEl.textContent = rules.join('\n');
	}

	function ensureExternalStylesheet(id, href) {
		if (document.getElementById(id)) return;
		const link = document.createElement('link');
		link.id = id;
		link.rel = 'stylesheet';
		link.href = href;
		document.head.appendChild(link);
	}

	function buildInlineTypoCss(props) {
		if (!props) return '';
		const out = [];
		if (props.font_family) {
			const fam = findFamilyByName(props.font_family);
			const fb = fam ? fam.fallback_stack : 'sans-serif';
			out.push("font-family: '" + props.font_family.replace(/'/g, '') + "', " + fb + ';');
		}
		if (props.font_size) out.push('font-size: ' + props.font_size + ';');
		if (props.font_weight) out.push('font-weight: ' + props.font_weight + ';');
		if (props.font_style) out.push('font-style: ' + props.font_style + ';');
		if (props.line_height) out.push('line-height: ' + props.line_height + ';');
		if (props.letter_spacing) out.push('letter-spacing: ' + props.letter_spacing + ';');
		if (props.text_decoration) out.push('text-decoration: ' + props.text_decoration + ';');
		if (props.text_transform) out.push('text-transform: ' + props.text_transform + ';');
		if (props.variable_axes && typeof props.variable_axes === 'object') {
			const pairs = [];
			['wght', 'wdth', 'opsz'].forEach(function (ax) {
				if (props.variable_axes[ax] !== undefined && props.variable_axes[ax] !== '') {
					pairs.push("'" + ax + "' " + Number(props.variable_axes[ax]));
				}
			});
			if (pairs.length) {
				out.push('font-variation-settings: ' + pairs.join(', ') + ';');
			}
		}
		return out.join(' ');
	}

	function getMergedTierProps(deviceMap, tier) {
		if (!deviceMap) return {};
		const base = Object.assign({}, deviceMap.default || {});
		if (tier !== 'default' && deviceMap[tier]) {
			Object.assign(base, deviceMap[tier]);
			if (deviceMap.default && deviceMap.default.variable_axes) {
				base.variable_axes = Object.assign({}, deviceMap.default.variable_axes, deviceMap[tier].variable_axes || {});
			}
		}
		return base;
	}

	function updateInlinePreviewStyles() {
		const scopedEl = document.getElementById('khattat-preview-scoped-rules');
		if (!scopedEl) return;

		const s = app.state.settings;
		const c = s.colors || {};
		const g = (s.typography && s.typography.general) || {};
		const wc = (s.typography && s.typography.woocommerce) || {};
		const tier = app.activeTier;
		const css = [];

		// Colors + General Typography scoped strictly to #khattat-inline-surface
		const root = '#khattat-inline-surface';
		const bodyCss = [buildInlineTypoCss(getMergedTierProps(g.body, tier))];
		if (c.text) bodyCss.push('color:' + c.text + ';');
		if (c.background) bodyCss.push('background-color:' + c.background + ';');
		if (bodyCss.join('').trim()) css.push(root + '{' + bodyCss.join('') + '}');

		const pCss = [buildInlineTypoCss(getMergedTierProps(g.paragraph, tier))];
		if (c.paragraphs) pCss.push('color:' + c.paragraphs + ';');
		if (pCss.join('').trim()) css.push(root + ' p{' + pCss.join('') + '}');

		if (c.headings) {
			css.push(root + ' h1,' + root + ' h2,' + root + ' h3,' + root + ' h4,' + root + ' h5,' + root + ' h6{color:' + c.headings + ';}');
		}
		['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].forEach(function (ht) {
			const hDecls = [buildInlineTypoCss(getMergedTierProps(g[ht], tier))];
			if (c[ht]) hDecls.push('color:' + c[ht] + ';');
			if (hDecls.join('').trim()) css.push(root + ' ' + ht + '{' + hDecls.join('') + '}');
		});

		const linkDecls = [buildInlineTypoCss(getMergedTierProps(g.links, tier))];
		if (c.links) linkDecls.push('color:' + c.links + ';');
		if (linkDecls.join('').trim()) css.push(root + ' a.kp-link{' + linkDecls.join('') + '}');
		if (c.links_hover) css.push(root + ' a.kp-link:hover{color:' + c.links_hover + ';}');

		const btnDecls = [buildInlineTypoCss(getMergedTierProps(g.buttons, tier))];
		if (c.buttons_text) btnDecls.push('color:' + c.buttons_text + ';');
		if (c.buttons_bg) btnDecls.push('background-color:' + c.buttons_bg + ';');
		if (c.buttons_border) btnDecls.push('border-color:' + c.buttons_border + ';border-style:solid;border-width:1px;');
		if (btnDecls.join('').trim()) css.push(root + ' button.kp-btn{' + btnDecls.join('') + '}');

		const btnHover = [];
		if (c.buttons_hover_text) btnHover.push('color:' + c.buttons_hover_text + ';');
		if (c.buttons_hover_bg) btnHover.push('background-color:' + c.buttons_hover_bg + ';');
		if (c.buttons_hover_border) btnHover.push('border-color:' + c.buttons_hover_border + ';');
		if (btnHover.length) css.push(root + ' button.kp-btn:hover{' + btnHover.join('') + '}');

		const btnFocus = [];
		if (c.buttons_focus_text) btnFocus.push('color:' + c.buttons_focus_text + ';');
		if (c.buttons_focus_bg) btnFocus.push('background-color:' + c.buttons_focus_bg + ';');
		if (c.buttons_focus_border) btnFocus.push('border-color:' + c.buttons_focus_border + ';');
		if (btnFocus.length) css.push(root + ' button.kp-btn:focus{' + btnFocus.join('') + '}');

		if (c.border) {
			css.push(root + ' .khattat-preview-wc-box, ' + root + ' blockquote.kp-quote, ' + root + ' input.kp-input{border-color:' + c.border + ';}');
		}

		// Blockquote & Input preview
		const bqCss = buildInlineTypoCss(getMergedTierProps(g.blockquotes, tier));
		if (bqCss) css.push(root + ' blockquote.kp-quote{' + bqCss + '}');
		const inCss = buildInlineTypoCss(getMergedTierProps(g.inputs, tier));
		if (inCss) css.push(root + ' input.kp-input{' + inCss + '}');

		// WooCommerce mini card preview
		const wcTitle = buildInlineTypoCss(getMergedTierProps(wc.product_title, tier));
		if (wcTitle) css.push(root + ' .kp-wc-title{' + wcTitle + '}');
		const wcPrice = buildInlineTypoCss(getMergedTierProps(wc.product_price, tier));
		if (wcPrice) css.push(root + ' .kp-wc-price{' + wcPrice + '}');
		const wcSale = buildInlineTypoCss(getMergedTierProps(wc.sale_price, tier));
		if (wcSale) css.push(root + ' .kp-wc-sale{' + wcSale + '}');

		// Custom Selectors interactive preview cards
		(s.custom_selectors || []).forEach(function (rule, idx) {
			const boxSel = '#khattat-cs-preview-' + idx;
			const normalDecls = [buildInlineTypoCss(getMergedTierProps(rule.typography || {}, tier))];
			if (rule.colors && rule.colors.color) normalDecls.push('color:' + rule.colors.color + ';');
			if (rule.colors && rule.colors.background_color) normalDecls.push('background-color:' + rule.colors.background_color + ';');
			if (rule.colors && rule.colors.border_color) normalDecls.push('border:1px solid ' + rule.colors.border_color + ';');
			if (normalDecls.join('').trim()) css.push(boxSel + '{' + normalDecls.join('') + '}');

			if (rule.hover) {
				const h = [];
				if (rule.hover.color) h.push('color:' + rule.hover.color + ';');
				if (rule.hover.background_color) h.push('background-color:' + rule.hover.background_color + ';');
				if (rule.hover.border_color) h.push('border-color:' + rule.hover.border_color + ';');
				if (rule.hover.text_decoration) h.push('text-decoration:' + rule.hover.text_decoration + ';');
				if (h.length) css.push(boxSel + ':hover{' + h.join('') + '}');
			}
			if (rule.focus) {
				const f = [];
				if (rule.focus.color) f.push('color:' + rule.focus.color + ';');
				if (rule.focus.background_color) f.push('background-color:' + rule.focus.background_color + ';');
				if (rule.focus.border_color) f.push('border-color:' + rule.focus.border_color + ';');
				if (rule.focus.text_decoration) f.push('text-decoration:' + rule.focus.text_decoration + ';');
				if (f.length) css.push(boxSel + ':focus{' + f.join('') + '}');
			}
		});

		scopedEl.textContent = css.join('\n');
	}

	/* --------------------------------------------------------------------------
	 * Modal Helper
	 * -------------------------------------------------------------------------- */
	function openModal(title, bodyHtml, footerButtons) {
		const backdrop = document.getElementById('khattat-modal-backdrop');
		const titleEl = document.getElementById('khattat-modal-title');
		const bodyEl = document.getElementById('khattat-modal-body');
		const footerEl = document.getElementById('khattat-modal-footer');

		titleEl.textContent = title;
		bodyEl.innerHTML = bodyHtml;
		footerEl.innerHTML = '';

		(footerButtons || []).forEach(function (btnSpec) {
			const b = document.createElement('button');
			b.type = 'button';
			b.className = btnSpec.className || 'button';
			b.textContent = btnSpec.label;
			b.addEventListener('click', function () {
				btnSpec.onClick(b, bodyEl);
			});
			footerEl.appendChild(b);
		});

		backdrop.hidden = false;
	}

	function closeModal() {
		const backdrop = document.getElementById('khattat-modal-backdrop');
		if (backdrop) backdrop.hidden = true;
	}

	/* --------------------------------------------------------------------------
	 * Navigation Sidebar (11 Mandatory Sections)
	 * -------------------------------------------------------------------------- */
	const NAV_ITEMS = [
		{ id: 'dashboard', labelKey: 'nav_dashboard', svg: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>' },
		{ id: 'font-library', labelKey: 'nav_font_library', svg: '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>' },
		{ id: 'google-fonts', labelKey: 'nav_google_fonts', svg: '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>' },
		{ id: 'upload-font', labelKey: 'nav_upload_font', svg: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>' },
		{ id: 'font-extractor', labelKey: 'nav_font_extractor', svg: '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/>' },
		{ id: 'typography', labelKey: 'nav_typography', svg: '<polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/>' },
		{ id: 'colors', labelKey: 'nav_colors', svg: '<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.9 0 1.6-.7 1.6-1.6 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.9.7-1.6 1.6-1.6H16c3.3 0 6-2.7 6-6 0-4.9-4.5-8.6-10-8.6z"/>' },
		{ id: 'custom-selectors', labelKey: 'nav_custom_selectors', svg: '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>' },
		{ id: 'responsive', labelKey: 'nav_responsive', svg: '<rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/>' },
		{ id: 'performance', labelKey: 'nav_performance', svg: '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>' },
		{ id: 'general', labelKey: 'nav_general', svg: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.77 1.02 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>' }
	];

	function renderSidebar() {
		const nav = document.getElementById('khattat-sidebar-nav');
		if (!nav) return;

		nav.innerHTML = NAV_ITEMS.map(function (item) {
			const active = app.activeTab === item.id ? ' is-active' : '';
			const icon = '<svg class="khattat-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' + item.svg + '</svg>';
			return '<button type="button" class="khattat-nav-btn' + active + '" data-tab="' + item.id + '">' + icon + '<span>' + esc(T[item.labelKey] || item.id) + '</span></button>';
		}).join('');

		nav.querySelectorAll('.khattat-nav-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				switchTab(btn.getAttribute('data-tab'));
			});
		});
	}

	function switchTab(tabId) {
		app.activeTab = tabId;
		renderSidebar();
		renderMainPanel();
	}

	/* --------------------------------------------------------------------------
	 * Main Panel Dispatcher
	 * -------------------------------------------------------------------------- */
	function renderMainPanel() {
		const main = document.getElementById('khattat-main-panel');
		if (!main) return;

		switch (app.activeTab) {
			case 'dashboard':
				renderDashboard(main);
				break;
			case 'font-library':
				renderFontLibrary(main);
				break;
			case 'google-fonts':
				renderGoogleFonts(main);
				break;
			case 'upload-font':
				renderUploadFont(main);
				break;
			case 'font-extractor':
				renderFontExtractor(main);
				break;
			case 'typography':
				renderTypography(main);
				break;
			case 'colors':
				renderColors(main);
				break;
			case 'custom-selectors':
				renderCustomSelectors(main);
				break;
			case 'responsive':
				renderResponsive(main);
				break;
			case 'performance':
				renderPerformance(main);
				break;
			case 'general':
				renderGeneral(main);
				break;
		}
		updateInlinePreviewStyles();
	}

	/* --------------------------------------------------------------------------
	 * 1. Dashboard
	 * -------------------------------------------------------------------------- */
	function renderDashboard(container) {
		const fontsCount = (app.state.fonts || []).length;
		const usedCount = (app.state.cache_status && app.state.cache_status.used_families) ? app.state.cache_status.used_families.length : 0;
		const selectorsCount = (app.state.settings.custom_selectors || []).length;
		const cacheSize = formatBytes(app.state.cache_status ? app.state.cache_status.file_size : 0);

		container.innerHTML = `
			<div class="khattat-card">
				<h2 class="khattat-card-title">${esc(T.dash_welcome_title)}</h2>
				<p class="khattat-card-desc">${esc(T.dash_welcome_desc)}</p>
			</div>

			<div class="khattat-stats-grid">
				<div class="khattat-stat-box">
					<div class="khattat-stat-value">${fontsCount}</div>
					<div class="khattat-stat-label">${esc(T.dash_stat_families)}</div>
				</div>
				<div class="khattat-stat-box">
					<div class="khattat-stat-value">${usedCount}</div>
					<div class="khattat-stat-label">${esc(T.dash_stat_used)}</div>
				</div>
				<div class="khattat-stat-box">
					<div class="khattat-stat-value">${selectorsCount}</div>
					<div class="khattat-stat-label">${esc(T.dash_stat_selectors)}</div>
				</div>
				<div class="khattat-stat-box">
					<div class="khattat-stat-value" dir="ltr">${esc(cacheSize)}</div>
					<div class="khattat-stat-label">${esc(T.dash_stat_cache)}</div>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.dash_quick_actions)}</h3>
				</div>
				<div style="display:flex;gap:10px;flex-wrap:wrap;">
					<button type="button" class="button button-primary" data-goto="google-fonts">${esc(T.dash_action_google)}</button>
					<button type="button" class="button button-secondary" data-goto="upload-font">${esc(T.dash_action_upload)}</button>
					<button type="button" class="button button-secondary" data-goto="font-extractor">${esc(T.dash_action_extract)}</button>
					<button type="button" class="button button-secondary" data-goto="typography">${esc(T.dash_action_typo)}</button>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.dash_about_title)}</h3>
				</div>
				<table class="khattat-table">
					<tbody>
						<tr><th style="width:180px;">${esc(T.dash_version)}</th><td><code>v${esc(app.state.version)}</code></td></tr>
						<tr><th>${esc(T.dash_developer)}</th><td><strong>A&amp;S Software Development Team</strong></td></tr>
						<tr><th>${esc(T.dash_website)}</th><td><a href="https://dev.aandsglobal.com" target="_blank" rel="noopener noreferrer">https://dev.aandsglobal.com</a></td></tr>
						<tr><th>${esc(T.dash_repository)}</th><td><a href="https://github.com/aandsdev/khattat" target="_blank" rel="noopener noreferrer">https://github.com/aandsdev/khattat</a></td></tr>
						<tr><th>${esc(T.dash_license)}</th><td>${esc(T.dash_license_val)}</td></tr>
					</tbody>
				</table>
			</div>
		`;

		container.querySelectorAll('[data-goto]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				switchTab(btn.getAttribute('data-goto'));
			});
		});
	}

	/* --------------------------------------------------------------------------
	 * 2. Central Font Library (with Filters, Edit, Usage & Smart Delete)
	 * -------------------------------------------------------------------------- */
	function renderFontLibrary(container) {
		const allFonts = app.state.fonts || [];
		const f = app.libFilter;

		const filtered = allFonts.filter(function (fam) {
			if (f.source && fam.source !== f.source) return false;
			if (f.family && fam.family_name !== f.family) return false;
			if (f.search && fam.family_name.toLowerCase().indexOf(f.search.toLowerCase()) === -1) return false;
			if (f.weight || f.style || f.format) {
				const ok = (fam.variants || []).some(function (v) {
					if (f.weight && String(v.font_weight) !== f.weight) return false;
					if (f.style && v.font_style !== f.style) return false;
					if (f.format && v.font_format !== f.format) return false;
					return true;
				});
				if (!ok) return false;
			}
			return true;
		});

		const familyOpts = ['<option value="">' + esc(T.lib_filter_family) + '</option>'].concat(
			allFonts.map(function (item) {
				const sel = f.family === item.family_name ? ' selected' : '';
				return '<option value="' + esc(item.family_name) + '"' + sel + '>' + esc(item.family_name) + '</option>';
			})
		).join('');

		const weightsList = ['100', '200', '300', '400', '500', '600', '700', '800', '900'];
		const weightOpts = ['<option value="">' + esc(T.lib_filter_weight) + '</option>'].concat(
			weightsList.map(function (w) {
				return '<option value="' + w + '"' + (f.weight === w ? ' selected' : '') + '>' + w + '</option>';
			})
		).join('');

		const sample = getSampleText();

		let cardsHtml = '';
		if (!filtered.length) {
			cardsHtml = '<div class="khattat-card"><p class="khattat-card-desc">' + esc(T.lib_empty) + '</p></div>';
		} else {
			cardsHtml = '<div class="khattat-font-grid">' + filtered.map(function (fam) {
				const sourceLabel = fam.source === 'google' ? T.lib_source_google : (fam.source === 'extracted' ? T.lib_source_extracted : T.lib_source_upload);
				const hostLabel = fam.hosting_mode === 'local' ? T.lib_hosting_local : T.lib_hosting_remote;
				const varBadge = fam.is_variable ? '<span class="khattat-badge khattat-badge-variable">' + esc(T.lib_variable_badge) + '</span>' : '';
				const useBadge = fam.usage_count > 0
					? '<span class="khattat-badge khattat-badge-used">' + esc(T.lib_in_use) + ' (' + fam.usage_count + ')</span>'
					: '<span class="khattat-badge khattat-badge-muted">' + esc(T.lib_unused) + '</span>';

				// Deduplicate display pills by weight+style+format
				const seenPills = {};
				const pills = [];
				(fam.variants || []).forEach(function (v) {
					const key = v.font_weight + '-' + v.font_style + '-' + v.font_format;
					if (!seenPills[key]) {
						seenPills[key] = true;
						pills.push('<span class="khattat-weight-pill">' + esc(v.font_weight + ' ' + v.font_style + ' · ' + String(v.font_format).toUpperCase()) + '</span>');
					}
				});

				const axesSummary = fam.is_variable && fam.axes
					? Object.keys(fam.axes).map(function (ax) {
						return ax + ': ' + fam.axes[ax].min + '–' + fam.axes[ax].max;
					}).join(' | ')
					: '';

				return `
					<div class="khattat-font-card">
						<div>
							<div class="khattat-font-card-head">
								<div>
									<h3 class="khattat-font-name">${esc(fam.family_name)}</h3>
									<div class="khattat-font-meta">
										<span>${esc(sourceLabel)}</span> · <span>${esc(hostLabel)}</span>
									</div>
								</div>
								<div style="display:flex;gap:4px;flex-wrap:wrap;">${varBadge}${useBadge}</div>
							</div>
							${axesSummary ? '<div style="margin-top:6px;font-size:11.5px;color:#135e96;" dir="ltr">' + esc(axesSummary) + '</div>' : ''}
						</div>

						<div class="khattat-preview-box" style="font-family:'${esc(fam.family_name.replace(/'/g, ''))}', ${esc(fam.fallback_stack)};">${esc(sample)}</div>

						<div class="khattat-weight-pills">${pills.join('')}</div>

						<div class="khattat-card-actions">
							<button type="button" class="button button-small" data-lib-edit="${fam.id}">${esc(T.lib_btn_edit)}</button>
							<button type="button" class="button button-small" data-lib-usage="${fam.id}">${esc(T.lib_btn_usage)}</button>
							<button type="button" class="button button-small khattat-btn-danger" data-lib-delete="${fam.id}">${esc(T.lib_btn_delete)}</button>
						</div>
					</div>
				`;
			}).join('') + '</div>';
		}

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<div>
						<h2 class="khattat-card-title">${esc(T.nav_font_library)}</h2>
					</div>
				</div>
				<div class="khattat-toolbar">
					<input type="search" id="khattat-lib-search" class="khattat-search-grow" placeholder="${esc(T.lib_search_placeholder)}" value="${esc(f.search)}" />
					<select id="khattat-lib-source">
						<option value="">${esc(T.lib_source_all)}</option>
						<option value="google"${f.source === 'google' ? ' selected' : ''}>${esc(T.lib_source_google)}</option>
						<option value="upload"${f.source === 'upload' ? ' selected' : ''}>${esc(T.lib_source_upload)}</option>
						<option value="extracted"${f.source === 'extracted' ? ' selected' : ''}>${esc(T.lib_source_extracted)}</option>
					</select>
					<select id="khattat-lib-family">${familyOpts}</select>
					<select id="khattat-lib-weight">${weightOpts}</select>
					<select id="khattat-lib-style">
						<option value="">${esc(T.lib_filter_style)}</option>
						<option value="normal"${f.style === 'normal' ? ' selected' : ''}>Normal</option>
						<option value="italic"${f.style === 'italic' ? ' selected' : ''}>Italic</option>
					</select>
					<select id="khattat-lib-format">
						<option value="">${esc(T.lib_filter_format)}</option>
						<option value="woff2"${f.format === 'woff2' ? ' selected' : ''}>WOFF2</option>
						<option value="woff"${f.format === 'woff' ? ' selected' : ''}>WOFF</option>
						<option value="ttf"${f.format === 'ttf' ? ' selected' : ''}>TTF</option>
						<option value="css2"${f.format === 'css2' ? ' selected' : ''}>Google CSS2</option>
					</select>
				</div>
			</div>
			${cardsHtml}
		`;

		// Filter listeners
		const bindFilter = function (id, key) {
			const el = document.getElementById(id);
			if (!el) return;
			el.addEventListener(key === 'search' ? 'input' : 'change', function () {
				app.libFilter[key] = el.value;
				renderFontLibrary(container);
				if (key === 'search') {
					const input = document.getElementById('khattat-lib-search');
					if (input) {
						input.focus();
						input.setSelectionRange(input.value.length, input.value.length);
					}
				}
			});
		};
		bindFilter('khattat-lib-search', 'search');
		bindFilter('khattat-lib-source', 'source');
		bindFilter('khattat-lib-family', 'family');
		bindFilter('khattat-lib-weight', 'weight');
		bindFilter('khattat-lib-style', 'style');
		bindFilter('khattat-lib-format', 'format');

		// Edit family & files modal
		container.querySelectorAll('[data-lib-edit]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const id = Number(btn.getAttribute('data-lib-edit'));
				const fam = allFonts.find(function (x) { return x.id === id; });
				if (fam) openEditFamilyModal(fam);
			});
		});

		// Usage modal
		container.querySelectorAll('[data-lib-usage]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const id = Number(btn.getAttribute('data-lib-usage'));
				const fam = allFonts.find(function (x) { return x.id === id; });
				if (fam) openUsageModal(fam);
			});
		});

		// Smart Delete
		container.querySelectorAll('[data-lib-delete]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const id = Number(btn.getAttribute('data-lib-delete'));
				const fam = allFonts.find(function (x) { return x.id === id; });
				if (fam) triggerSmartDelete(fam);
			});
		});
	}

	function openEditFamilyModal(fam) {
		const stackOptions = [
			'sans-serif',
			'serif',
			'monospace',
			'system-ui, -apple-system, sans-serif',
			'Tahoma, Arial, sans-serif'
		].map(function (st) {
			return '<option value="' + esc(st) + '"' + (fam.fallback_stack === st ? ' selected' : '') + '>' + esc(st) + '</option>';
		}).join('');

		const rows = (fam.variants || []).map(function (v) {
			return `
				<tr data-vid="${v.id}">
					<td dir="ltr"><input type="text" class="km-v-weight" value="${esc(v.font_weight)}" style="width:76px;" /></td>
					<td>
						<select class="km-v-style">
							<option value="normal"${v.font_style === 'normal' ? ' selected' : ''}>normal</option>
							<option value="italic"${v.font_style === 'italic' ? ' selected' : ''}>italic</option>
						</select>
					</td>
					<td><code>${esc(String(v.font_format).toUpperCase())}</code> ${v.file_size ? '(' + esc(formatBytes(v.file_size)) + ')' : ''}</td>
					<td>
						${v.font_format !== 'css2' ? '<input type="checkbox" class="km-v-preload"' + (v.preload ? ' checked' : '') + ' />' : '—'}
					</td>
					<td>
						<a href="${esc(v.file_url)}" target="_blank" rel="noopener noreferrer" style="margin-inline-end:8px;">${esc(T.lbl_file_link)}</a>
						<button type="button" class="button-link khattat-btn-danger km-v-del" data-del-vid="${v.id}">${esc(T.lib_delete_variant)}</button>
					</td>
				</tr>
			`;
		}).join('');

		const html = `
			<div class="khattat-form-grid" style="margin-bottom:16px;">
				<div class="khattat-field">
					<label>${esc(T.lib_family_name)}</label>
					<input type="text" id="km-fam-name" value="${esc(fam.family_name)}" />
				</div>
				<div class="khattat-field">
					<label>${esc(T.lib_fallback_stack)}</label>
					<select id="km-fam-fallback" dir="ltr">${stackOptions}</select>
				</div>
			</div>
			<div class="khattat-field" style="margin-bottom:16px;">
				<label>${esc(T.lib_notes)}</label>
				<input type="text" id="km-fam-notes" value="${esc(fam.notes || '')}" />
			</div>
			<div class="khattat-table-wrap">
				<table class="khattat-table">
					<thead>
						<tr>
							<th>${esc(T.col_weight)}</th>
							<th>${esc(T.col_style)}</th>
							<th>${esc(T.col_format)}</th>
							<th>${esc(T.lib_preload_col)}</th>
							<th>${esc(T.col_file)}</th>
						</tr>
					</thead>
					<tbody>${rows}</tbody>
				</table>
			</div>
		`;

		openModal(T.lib_edit_modal_title + ' — ' + fam.family_name, html, [
			{ label: T.btn_cancel, className: 'button', onClick: closeModal },
			{
				label: T.btn_save,
				className: 'button button-primary',
				onClick: async function (btn, bodyEl) {
					btn.disabled = true;
					try {
						const variantsPayload = [];
						bodyEl.querySelectorAll('tr[data-vid]').forEach(function (tr) {
							const preloadEl = tr.querySelector('.km-v-preload');
							variantsPayload.push({
								id: Number(tr.getAttribute('data-vid')),
								font_weight: tr.querySelector('.km-v-weight').value,
								font_style: tr.querySelector('.km-v-style').value,
								preload: preloadEl ? preloadEl.checked : false
							});
						});

						const res = await apiFetch('/fonts/' + fam.id, {
							method: 'PUT',
							body: {
								family_name: bodyEl.querySelector('#km-fam-name').value,
								fallback_stack: bodyEl.querySelector('#km-fam-fallback').value,
								notes: bodyEl.querySelector('#km-fam-notes').value,
								variants: variantsPayload
							}
						});
						app.state.fonts = res.fonts;
						app.state.settings = res.settings;
						app.state.cache_status = res.cache_status;
						refreshAdminFontFaces();
						closeModal();
						renderMainPanel();
						notify(res.message);
					} catch (err) {
						notify(err.message, 'error');
						btn.disabled = false;
					}
				}
			}
		]);

		// Bind individual variant deletion inside modal
		document.querySelectorAll('[data-del-vid]').forEach(function (delBtn) {
			delBtn.addEventListener('click', async function () {
				const vid = Number(delBtn.getAttribute('data-del-vid'));
				delBtn.disabled = true;
				try {
					const res = await apiFetch('/fonts/variants/' + vid, { method: 'DELETE' });
					app.state.fonts = res.fonts;
					app.state.cache_status = res.cache_status;
					refreshAdminFontFaces();
					closeModal();
					renderMainPanel();
					notify(res.message);
				} catch (err) {
					notify(err.message, 'error');
					delBtn.disabled = false;
				}
			});
		});
	}

	function openUsageModal(fam) {
		const usages = fam.usages || [];
		let body = '';
		if (!usages.length) {
			body = '<p>' + esc(T.lib_usage_none) + '</p>';
		} else {
			body = '<div class="khattat-table-wrap"><table class="khattat-table"><thead><tr><th>' + esc(T.col_section) + '</th><th>' + esc(T.col_element) + '</th><th>' + esc(T.col_device) + '</th></tr></thead><tbody>' +
				usages.map(function (u) {
					return '<tr><td>' + esc(u.section) + '</td><td>' + esc(u.element) + '</td><td>' + esc(u.device) + '</td></tr>';
				}).join('') + '</tbody></table></div>';
		}
		openModal(T.lib_usage_modal_title + ' — ' + fam.family_name, body, [
			{ label: T.btn_close, className: 'button button-primary', onClick: closeModal }
		]);
	}

	async function triggerSmartDelete(fam) {
		try {
			// First call checks server-side usage without force flag
			const probe = await apiFetch('/fonts/' + fam.id + '?confirmed=false', { method: 'DELETE' });
			if (probe.requires_confirmation) {
				const usageRows = (probe.usages || []).map(function (u) {
					return '<li><strong>' + esc(u.section) + '</strong> &rarr; ' + esc(u.element) + ' (' + esc(u.device) + ')</li>';
				}).join('');

				const warnHtml = `
					<div class="khattat-warn-alert">${esc(probe.message)}</div>
					<ul style="margin:10px 18px;line-height:1.7;">${usageRows}</ul>
				`;

				openModal(T.lib_smart_del_title, warnHtml, [
					{ label: T.btn_cancel, className: 'button', onClick: closeModal },
					{
						label: T.lib_smart_del_confirm,
						className: 'button button-primary',
						onClick: async function (btn) {
							btn.disabled = true;
							try {
								const finalRes = await apiFetch('/fonts/' + fam.id + '?confirmed=true', { method: 'DELETE' });
								app.state.fonts = finalRes.fonts;
								app.state.settings = finalRes.settings;
								app.state.cache_status = finalRes.cache_status;
								refreshAdminFontFaces();
								closeModal();
								renderMainPanel();
								notify(T.msg_font_deleted);
							} catch (e) {
								notify(e.message, 'error');
								btn.disabled = false;
							}
						}
					}
				]);
				return;
			}

			// Not used anywhere — deleted cleanly
			app.state.fonts = probe.fonts;
			app.state.cache_status = probe.cache_status;
			refreshAdminFontFaces();
			renderMainPanel();
			notify(T.msg_font_deleted);
		} catch (err) {
			notify(err.message, 'error');
		}
	}

	/* --------------------------------------------------------------------------
	 * 3. Google Fonts (Search, Preview, Weight/Style Picker, Remote vs Local)
	 * -------------------------------------------------------------------------- */
	function renderGoogleFonts(container) {
		const sample = getSampleText();
		const items = app.gfFilter.items || [];

		// Load lightweight preview stylesheet for visible Google Fonts cards (first 16)
		items.slice(0, 16).forEach(function (gf) {
			if (!app.loadedGooglePreviews[gf.family]) {
				app.loadedGooglePreviews[gf.family] = true;
				const url = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(gf.family).replace(/%20/g, '+') + '&display=swap';
				ensureExternalStylesheet('khattat-gf-prev-' + gf.family.replace(/\s+/g, '-'), url);
			}
		});

		const cards = items.map(function (gf) {
			const existing = findFamilyByName(gf.family);
			const btnLabel = existing ? T.gf_already_added : T.gf_configure_add;
			const varTag = gf.is_variable ? '<span class="khattat-badge khattat-badge-variable">Variable</span>' : '';

			return `
				<div class="khattat-font-card">
					<div>
						<div class="khattat-font-card-head">
							<h3 class="khattat-font-name" dir="ltr">${esc(gf.family)}</h3>
							<div>${varTag}</div>
						</div>
						<div class="khattat-font-meta">
							<span>${esc(gf.category)}</span> · <span>${esc((gf.weights || []).length)} ${esc(T.lbl_weights_unit)}</span> · <span>${esc((gf.subsets || []).join(', '))}</span>
						</div>
					</div>
					<div class="khattat-preview-box" style="font-family:'${esc(gf.family)}', sans-serif;">${esc(sample)}</div>
					<div class="khattat-card-actions">
						<button type="button" class="button ${existing ? 'button-secondary' : 'button-primary'}" data-gf-pick="${esc(gf.family)}">${esc(btnLabel)}</button>
					</div>
				</div>
			`;
		}).join('');

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<h2 class="khattat-card-title">${esc(T.nav_google_fonts)}</h2>
				</div>
				<form id="khattat-gf-search-form" class="khattat-toolbar">
					<input type="search" id="khattat-gf-query" class="khattat-search-grow" placeholder="${esc(T.gf_search_placeholder)}" value="${esc(app.gfFilter.query)}" />
					<select id="khattat-gf-subset">
						<option value="all"${app.gfFilter.subset === 'all' ? ' selected' : ''}>${esc(T.gf_subset_all)}</option>
						<option value="arabic"${app.gfFilter.subset === 'arabic' ? ' selected' : ''}>${esc(T.gf_subset_arabic)}</option>
						<option value="latin"${app.gfFilter.subset === 'latin' ? ' selected' : ''}>${esc(T.gf_subset_latin)}</option>
					</select>
					<button type="submit" class="button button-secondary">${esc(T.btn_search)}</button>
				</form>
			</div>
			<div class="khattat-font-grid">${cards}</div>
		`;

		const runSearch = async function () {
			app.gfFilter.query = document.getElementById('khattat-gf-query').value;
			app.gfFilter.subset = document.getElementById('khattat-gf-subset').value;
			try {
				const res = await apiFetch('/google-fonts?query=' + encodeURIComponent(app.gfFilter.query) + '&subset=' + encodeURIComponent(app.gfFilter.subset));
				app.gfFilter.items = res.items || [];
				renderGoogleFonts(container);
			} catch (err) {
				notify(err.message, 'error');
			}
		};

		document.getElementById('khattat-gf-search-form').addEventListener('submit', function (e) {
			e.preventDefault();
			runSearch();
		});
		document.getElementById('khattat-gf-subset').addEventListener('change', runSearch);

		container.querySelectorAll('[data-gf-pick]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const famName = btn.getAttribute('data-gf-pick');
				const spec = items.find(function (i) { return i.family === famName; });
				if (spec) openGoogleFontModal(spec);
			});
		});
	}

	function openGoogleFontModal(gf) {
		const defaultChecked = ['400', '700'];
		const weightBoxes = (gf.weights || ['400']).map(function (w) {
			const chk = defaultChecked.indexOf(w) !== -1 || (gf.weights.length === 1) ? ' checked' : '';
			return `<label style="display:inline-flex;align-items:center;gap:5px;margin-inline-end:12px;"><input type="checkbox" class="kgf-weight" value="${esc(w)}"${chk} /> <span dir="ltr">${esc(w)}</span></label>`;
		}).join('');

		const styleBoxes = (gf.styles || ['normal']).map(function (st) {
			const chk = st === 'normal' ? ' checked' : '';
			return `<label style="display:inline-flex;align-items:center;gap:5px;margin-inline-end:14px;"><input type="checkbox" class="kgf-style" value="${esc(st)}"${chk} /> <span>${esc(st)}</span></label>`;
		}).join('');

		const html = `
			<div class="khattat-preview-box" style="margin-bottom:14px;font-family:'${esc(gf.family)}', sans-serif;">${esc(getSampleText())}</div>

			<div style="margin-bottom:14px;">
				<div style="font-weight:600;margin-bottom:6px;font-size:13px;">${esc(T.gf_select_weights)}</div>
				<div>${weightBoxes}</div>
			</div>

			<div style="margin-bottom:14px;">
				<div style="font-weight:600;margin-bottom:6px;font-size:13px;">${esc(T.gf_select_styles)}</div>
				<div>${styleBoxes}</div>
			</div>

			<div>
				<div style="font-weight:600;margin-bottom:8px;font-size:13px;">${esc(T.gf_hosting_method)}</div>
				<label class="khattat-checkbox-row" style="padding:10px;border:1px solid #dcdcde;border-radius:5px;">
					<input type="radio" name="kgf-hosting" value="local" checked />
					<div>
						<strong>${esc(T.gf_host_local_title)}</strong>
						<div style="font-size:12px;color:#646970;">${esc(T.gf_host_local_desc)}</div>
					</div>
				</label>
				<label class="khattat-checkbox-row" style="padding:10px;border:1px solid #dcdcde;border-radius:5px;">
					<input type="radio" name="kgf-hosting" value="remote" />
					<div>
						<strong>${esc(T.gf_host_remote_title)}</strong>
						<div style="font-size:12px;color:#646970;">${esc(T.gf_host_remote_desc)}</div>
					</div>
				</label>
			</div>
		`;

		openModal(T.gf_modal_title + ' — ' + gf.family, html, [
			{ label: T.btn_cancel, className: 'button', onClick: closeModal },
			{
				label: T.gf_btn_add_now,
				className: 'button button-primary',
				onClick: async function (btn, bodyEl) {
					const weights = Array.from(bodyEl.querySelectorAll('.kgf-weight:checked')).map(function (el) { return el.value; });
					const styles = Array.from(bodyEl.querySelectorAll('.kgf-style:checked')).map(function (el) { return el.value; });
					const hosting = bodyEl.querySelector('input[name="kgf-hosting"]:checked').value;

					btn.disabled = true;
					btn.textContent = T.gf_adding;
					try {
						const res = await apiFetch('/google-fonts/add', {
							method: 'POST',
							body: {
								family: gf.family,
								weights: weights.length ? weights : ['400'],
								styles: styles.length ? styles : ['normal'],
								hosting_mode: hosting
							}
						});
						app.state.fonts = res.fonts;
						app.state.cache_status = res.cache_status;
						refreshAdminFontFaces();
						closeModal();
						renderMainPanel();
						notify(res.message);
					} catch (err) {
						notify(err.message, 'error');
						btn.disabled = false;
						btn.textContent = T.gf_btn_add_now;
					}
				}
			}
		]);
	}

	/* --------------------------------------------------------------------------
	 * 4. Upload Custom Font (WOFF2, WOFF, TTF)
	 * -------------------------------------------------------------------------- */
	function renderUploadFont(container) {
		const datalistOpts = (app.state.fonts || []).map(function (f) {
			return '<option value="' + esc(f.family_name) + '"></option>';
		}).join('');

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<div>
						<h2 class="khattat-card-title">${esc(T.up_title)}</h2>
						<p class="khattat-card-desc">${esc(T.up_desc)}</p>
					</div>
				</div>

				<form id="khattat-upload-form">
					<datalist id="khattat-existing-families">${datalistOpts}</datalist>
					<div class="khattat-form-grid" style="margin-bottom:14px;">
						<div class="khattat-field">
							<label for="kup-family">${esc(T.lib_family_name)} *</label>
							<input type="text" id="kup-family" list="khattat-existing-families" required placeholder="${esc(T.up_family_placeholder)}" />
						</div>
						<div class="khattat-field">
							<label for="kup-weight">${esc(T.up_weight_label)}</label>
							<select id="kup-weight" dir="ltr">
								<option value="100">100 (Thin)</option>
								<option value="200">200 (Extra Light)</option>
								<option value="300">300 (Light)</option>
								<option value="400" selected>400 (Regular / Normal)</option>
								<option value="500">500 (Medium)</option>
								<option value="600">600 (Semi Bold)</option>
								<option value="700">700 (Bold)</option>
								<option value="800">800 (Extra Bold)</option>
								<option value="900">900 (Black)</option>
								<option value="100 900">${esc(T.up_weight_variable)}</option>
							</select>
						</div>
						<div class="khattat-field">
							<label for="kup-style">${esc(T.up_style_label)}</label>
							<select id="kup-style">
								<option value="normal">Normal</option>
								<option value="italic">Italic</option>
							</select>
						</div>
						<div class="khattat-field">
							<label for="kup-fallback">${esc(T.lib_fallback_stack)}</label>
							<select id="kup-fallback" dir="ltr">
								<option value="sans-serif">sans-serif</option>
								<option value="serif">serif</option>
								<option value="monospace">monospace</option>
								<option value="Tahoma, Arial, sans-serif">Tahoma, Arial, sans-serif</option>
							</select>
						</div>
					</div>

					<div class="khattat-field" style="margin-bottom:14px;">
						<label for="kup-file">${esc(T.up_file_label)} *</label>
						<input type="file" id="kup-file" accept=".woff2,.woff,.ttf" required />
					</div>

					<label class="khattat-checkbox-row">
						<input type="checkbox" id="kup-preload" />
						<span>${esc(T.up_preload_label)}</span>
					</label>

					<div id="kup-preview-wrap" style="margin:14px 0;" hidden>
						<div style="font-size:12.5px;color:#646970;margin-bottom:6px;">${esc(T.up_live_preview)}</div>
						<div id="kup-preview-box" class="khattat-preview-box">${esc(getSampleText())}</div>
					</div>

					<div style="margin-top:16px;">
						<button type="submit" id="kup-submit-btn" class="button button-primary">${esc(T.up_submit)}</button>
					</div>
				</form>
			</div>
		`;

		const fileInput = document.getElementById('kup-file');
		const famInput = document.getElementById('kup-family');

		fileInput.addEventListener('change', async function () {
			const file = fileInput.files && fileInput.files[0];
			if (!file) return;

			// Auto-suggest clean family name if empty
			if (!famInput.value.trim()) {
				const base = file.name.replace(/\.(woff2|woff|ttf)$/i, '').replace(/[-_](regular|bold|light|medium|thin|black|italic|\d{3})/ig, '');
				famInput.value = base.replace(/[-_]+/g, ' ').trim();
			}

			// Instant client-side FontFace preview before server upload
			if (typeof window.FontFace !== 'undefined') {
				try {
					const buf = await file.arrayBuffer();
					const tempName = 'KhattatUploadPreview_' + Date.now();
					const ff = new window.FontFace(tempName, buf);
					await ff.load();
					document.fonts.add(ff);
					const pWrap = document.getElementById('kup-preview-wrap');
					const pBox = document.getElementById('kup-preview-box');
					pBox.style.fontFamily = "'" + tempName + "', sans-serif";
					pWrap.hidden = false;
				} catch (e) {
					// Server-side FontValidator will still perform definitive check
				}
			}
		});

		document.getElementById('khattat-upload-form').addEventListener('submit', async function (e) {
			e.preventDefault();
			const file = fileInput.files && fileInput.files[0];
			if (!file) return;

			const btn = document.getElementById('kup-submit-btn');
			btn.disabled = true;
			btn.textContent = T.up_uploading;

			const fd = new FormData();
			fd.append('font_file', file);
			fd.append('family_name', famInput.value);
			fd.append('font_weight', document.getElementById('kup-weight').value);
			fd.append('font_style', document.getElementById('kup-style').value);
			fd.append('fallback_stack', document.getElementById('kup-fallback').value);
			fd.append('preload', document.getElementById('kup-preload').checked ? 'true' : 'false');

			try {
				const res = await apiFetch('/fonts/upload', {
					method: 'POST',
					body: fd
				});
				app.state.fonts = res.fonts;
				app.state.cache_status = res.cache_status;
				refreshAdminFontFaces();
				notify(res.message);
				switchTab('font-library');
			} catch (err) {
				notify(err.message, 'error');
				btn.disabled = false;
				btn.textContent = T.up_submit;
			}
		});
	}

	/* --------------------------------------------------------------------------
	 * 5. Smart Font Extractor (Page URL & CSS URL + Defined vs Used Separation)
	 * -------------------------------------------------------------------------- */
	function renderFontExtractor(container) {
		const ex = app.extractor;

		let reportHtml = '';
		if (ex.report) {
			const r = ex.report;
			const activeList = ex.activeSubTab === 'used'
				? (r.used_fonts || [])
				: (ex.activeSubTab === 'unused' ? (r.defined_unused_fonts || []) : (r.defined_fonts || []));

			const rowsHtml = !activeList.length
				? '<tr><td colspan="7">' + esc(T.ex_no_fonts_found) + '</td></tr>'
				: activeList.map(function (item, idx) {
					const rowKey = item.family_name + '|' + item.font_weight + '|' + item.font_style + '|' + item.font_url;
					const checked = ex.selected[rowKey] ? ' checked' : '';
					const method = ex.methods[rowKey] || 'local';
					const disabled = !item.importable ? ' disabled' : '';

					const selectorsEvidence = (item.matched_selectors && item.matched_selectors.length)
						? '<div style="margin-top:5px;font-size:11px;"><strong>' + esc(T.ex_matched_selectors) + '</strong> ' +
							item.matched_selectors.map(function (s) { return '<span class="khattat-code-chip">' + esc(s) + '</span>'; }).join(' ') +
							' (' + esc(T.ex_matched_elements) + ' ' + Number(item.matched_elements) + ')</div>'
						: '';

					return `
						<tr>
							<td><input type="checkbox" class="kex-row-check" data-rkey="${esc(rowKey)}"${checked}${disabled} /></td>
							<td>
								<strong>${esc(item.family_name)}</strong>
								${item.is_variable ? ' <span class="khattat-badge khattat-badge-variable">Variable</span>' : ''}
							</td>
							<td dir="ltr">${esc(item.font_weight)} / ${esc(item.font_style)}</td>
							<td><code>${esc(String(item.font_format).toUpperCase())}</code></td>
							<td>
								<div>
									<span class="khattat-badge ${item.is_used ? 'khattat-badge-used' : 'khattat-badge-muted'}">${esc(item.usage_status)}</span>
									<span class="khattat-badge ${item.accessible ? 'khattat-badge-free' : 'khattat-badge-warn'}">${esc(item.access_label)}</span>
								</div>
								${selectorsEvidence}
							</td>
							<td style="max-width:230px;word-break:break-all;font-size:11.5px;">
								<div dir="ltr"><a href="${esc(item.font_url)}" target="_blank" rel="noopener noreferrer">${esc(T.lbl_file_link)}</a></div>
								<div style="color:#646970;">${esc(T.lbl_source_prefix)} <span dir="ltr">${esc(item.source_url)}</span></div>
							</td>
							<td>
								<select class="kex-row-method" data-rkey="${esc(rowKey)}"${disabled}>
									<option value="local"${method === 'local' ? ' selected' : ''}>${esc(T.ex_method_local)}</option>
									<option value="remote"${method === 'remote' ? ' selected' : ''}>${esc(T.ex_method_remote)}</option>
								</select>
							</td>
						</tr>
					`;
				}).join('');

			const limItems = (r.limitations || []).map(function (l) {
				return '<li>' + esc(l) + '</li>';
			}).join('');

			reportHtml = `
				<div class="khattat-card">
					<div class="khattat-subtabs">
						<button type="button" class="khattat-subtab-btn${ex.activeSubTab === 'used' ? ' is-active' : ''}" data-extab="used">
							${esc(T.ex_tab_used)} (${(r.used_fonts || []).length})
						</button>
						<button type="button" class="khattat-subtab-btn${ex.activeSubTab === 'defined' ? ' is-active' : ''}" data-extab="defined">
							${esc(T.ex_tab_defined)} (${(r.defined_fonts || []).length})
						</button>
						<button type="button" class="khattat-subtab-btn${ex.activeSubTab === 'unused' ? ' is-active' : ''}" data-extab="unused">
							${esc(T.ex_tab_unused)} (${(r.defined_unused_fonts || []).length})
						</button>
					</div>

					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:10px;">
						<label style="font-size:12.5px;display:inline-flex;align-items:center;gap:6px;">
							<input type="checkbox" id="kex-select-all" /> ${esc(T.ex_select_all)}
						</label>
						<button type="button" id="kex-import-btn" class="button button-primary">${esc(T.ex_import_selected)}</button>
					</div>

					<div class="khattat-table-wrap">
						<table class="khattat-table">
							<thead>
								<tr>
									<th>${esc(T.ex_col_select)}</th>
									<th>${esc(T.ex_col_family)}</th>
									<th>${esc(T.ex_col_weight_style)}</th>
									<th>${esc(T.ex_col_format)}</th>
									<th>${esc(T.ex_col_status)}</th>
									<th>${esc(T.ex_col_source)}</th>
									<th>${esc(T.ex_col_method)}</th>
								</tr>
							</thead>
							<tbody>${rowsHtml}</tbody>
						</table>
					</div>

					<div class="khattat-info-alert">
						<strong>${esc(T.ex_limitations_title)}:</strong>
						<ul style="margin:6px 18px 0;">${limItems}</ul>
					</div>
				</div>
			`;
		}

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<div>
						<h2 class="khattat-card-title">${esc(T.ex_title)}</h2>
						<p class="khattat-card-desc">${esc(T.ex_desc)}</p>
					</div>
				</div>

				<form id="khattat-extractor-form">
					<div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:12px;">
						<label class="khattat-checkbox-row">
							<input type="radio" name="kex-mode" value="page_url"${ex.mode === 'page_url' ? ' checked' : ''} />
							<span>${esc(T.ex_mode_page)}</span>
						</label>
						<label class="khattat-checkbox-row">
							<input type="radio" name="kex-mode" value="css_url"${ex.mode === 'css_url' ? ' checked' : ''} />
							<span>${esc(T.ex_mode_css)}</span>
						</label>
					</div>

					<div class="khattat-toolbar">
						<input type="url" id="kex-url-input" class="khattat-search-grow" dir="ltr" required placeholder="${esc(T.ex_url_placeholder)}" value="${esc(ex.url)}" />
						<button type="submit" id="kex-analyze-btn" class="button button-primary"${ex.loading ? ' disabled' : ''}>
							${esc(ex.loading ? T.ex_analyzing : T.ex_btn_analyze)}
						</button>
					</div>
				</form>
			</div>
			${reportHtml}
		`;

		container.querySelectorAll('input[name="kex-mode"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				ex.mode = radio.value;
			});
		});

		document.getElementById('khattat-extractor-form').addEventListener('submit', async function (e) {
			e.preventDefault();
			ex.url = document.getElementById('kex-url-input').value.trim();
			if (!ex.url) return;

			ex.loading = true;
			renderFontExtractor(container);

			try {
				const res = await apiFetch('/extractor/analyze', {
					method: 'POST',
					body: { url: ex.url, mode: ex.mode }
				});
				ex.report = res.report;
				ex.selected = {};
				ex.methods = {};
				ex.activeSubTab = (res.report.used_fonts && res.report.used_fonts.length) ? 'used' : 'defined';
			} catch (err) {
				notify(err.message, 'error');
			} finally {
				ex.loading = false;
				renderFontExtractor(container);
			}
		});

		container.querySelectorAll('[data-extab]').forEach(function (tabBtn) {
			tabBtn.addEventListener('click', function () {
				ex.activeSubTab = tabBtn.getAttribute('data-extab');
				renderFontExtractor(container);
			});
		});

		container.querySelectorAll('.kex-row-check').forEach(function (chk) {
			chk.addEventListener('change', function () {
				ex.selected[chk.getAttribute('data-rkey')] = chk.checked;
			});
		});

		container.querySelectorAll('.kex-row-method').forEach(function (sel) {
			sel.addEventListener('change', function () {
				ex.methods[sel.getAttribute('data-rkey')] = sel.value;
			});
		});

		const selAll = document.getElementById('kex-select-all');
		if (selAll) {
			selAll.addEventListener('change', function () {
				container.querySelectorAll('.kex-row-check:not(:disabled)').forEach(function (chk) {
					chk.checked = selAll.checked;
					ex.selected[chk.getAttribute('data-rkey')] = selAll.checked;
				});
			});
		}

		const importBtn = document.getElementById('kex-import-btn');
		if (importBtn && ex.report) {
			importBtn.addEventListener('click', async function () {
				const allDefined = ex.report.defined_fonts || [];
				const chosen = [];
				allDefined.forEach(function (item) {
					const rkey = item.family_name + '|' + item.font_weight + '|' + item.font_style + '|' + item.font_url;
					if (ex.selected[rkey] && item.importable) {
						chosen.push(Object.assign({}, item, { hosting_mode: ex.methods[rkey] || 'local' }));
					}
				});

				if (!chosen.length) {
					notify(T.msg_select_one_font, 'warning');
					return;
				}

				importBtn.disabled = true;
				importBtn.textContent = T.ex_importing;

				try {
					const res = await apiFetch('/extractor/import', {
						method: 'POST',
						body: { items: chosen }
					});
					app.state.fonts = res.fonts;
					app.state.cache_status = res.cache_status;
					refreshAdminFontFaces();
					notify(res.message);
					if (res.errors && res.errors.length) {
						notify(res.errors.join(' | '), 'warning');
					}
				} catch (err) {
					notify(err.message, 'error');
				} finally {
					importBtn.disabled = false;
					importBtn.textContent = T.ex_import_selected;
				}
			});
		}
	}

	/* --------------------------------------------------------------------------
	 * Shared Controls Builder for Typography & Variable Font Axes
	 * -------------------------------------------------------------------------- */
	function renderTypographyControlsHtml(props, prefixId) {
		const p = props || {};
		const fontOpts = ['<option value="">' + esc(T.prop_inherit_theme) + '</option>'].concat(
			(app.state.fonts || []).map(function (f) {
				const sel = p.font_family === f.family_name ? ' selected' : '';
				const tag = f.is_variable ? ' (Variable)' : '';
				return '<option value="' + esc(f.family_name) + '"' + sel + '>' + esc(f.family_name + tag) + '</option>';
			})
		).join('');

		const weights = ['', '100', '200', '300', '400', '500', '600', '700', '800', '900'];
		const weightOpts = weights.map(function (w) {
			return '<option value="' + w + '"' + (String(p.font_weight || '') === w ? ' selected' : '') + '>' + (w || '—') + '</option>';
		}).join('');

		// Variable Font Axes Panel if selected font is Variable!
		const selectedFam = findFamilyByName(p.font_family);
		let axesHtml = '';
		if (selectedFam && selectedFam.is_variable && selectedFam.axes) {
			const axesKeys = Object.keys(selectedFam.axes);
			if (axesKeys.length) {
				const rows = axesKeys.map(function (ax) {
					const spec = selectedFam.axes[ax];
					const curVal = (p.variable_axes && p.variable_axes[ax] !== undefined) ? p.variable_axes[ax] : '';
					const sliderVal = curVal !== '' ? curVal : spec.default;
					return `
						<div class="khattat-axis-row">
							<label style="font-size:12px;font-weight:500;" dir="ltr">${esc(spec.label || ax)}</label>
							<input type="range" min="${spec.min}" max="${spec.max}" step="${spec.step || 1}" value="${esc(sliderVal)}" data-axis-slider="${esc(ax)}" data-prefix="${esc(prefixId)}" />
							<input type="number" min="${spec.min}" max="${spec.max}" step="${spec.step || 1}" value="${esc(curVal)}" placeholder="${esc(spec.default)}" data-prop-axis="${esc(ax)}" dir="ltr" />
						</div>
					`;
				}).join('');
				axesHtml = `<div class="khattat-axes-box"><div class="khattat-axes-title">${esc(T.prop_variable_axes)}</div>${rows}</div>`;
			}
		}

		return `
			<div class="khattat-form-grid">
				<div class="khattat-field">
					<label>${esc(T.prop_font_family)}</label>
					<select data-tprop="font_family">${fontOpts}</select>
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_font_size)}</label>
					<input type="text" dir="ltr" placeholder="16px / 1.1rem" value="${esc(p.font_size || '')}" data-tprop="font_size" />
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_font_weight)}</label>
					<select dir="ltr" data-tprop="font_weight">${weightOpts}</select>
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_font_style)}</label>
					<select dir="ltr" data-tprop="font_style">
						<option value="">—</option>
						<option value="normal"${p.font_style === 'normal' ? ' selected' : ''}>normal</option>
						<option value="italic"${p.font_style === 'italic' ? ' selected' : ''}>italic</option>
					</select>
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_line_height)}</label>
					<input type="text" dir="ltr" placeholder="1.75 / 28px" value="${esc(p.line_height || '')}" data-tprop="line_height" />
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_letter_spacing)}</label>
					<input type="text" dir="ltr" placeholder="0px" value="${esc(p.letter_spacing || '')}" data-tprop="letter_spacing" />
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_text_decoration)}</label>
					<select dir="ltr" data-tprop="text_decoration">
						<option value="">—</option>
						<option value="none"${p.text_decoration === 'none' ? ' selected' : ''}>none</option>
						<option value="underline"${p.text_decoration === 'underline' ? ' selected' : ''}>underline</option>
						<option value="line-through"${p.text_decoration === 'line-through' ? ' selected' : ''}>line-through</option>
					</select>
				</div>
				<div class="khattat-field">
					<label>${esc(T.prop_text_transform)}</label>
					<select dir="ltr" data-tprop="text_transform">
						<option value="">—</option>
						<option value="none"${p.text_transform === 'none' ? ' selected' : ''}>none</option>
						<option value="uppercase"${p.text_transform === 'uppercase' ? ' selected' : ''}>uppercase</option>
						<option value="lowercase"${p.text_transform === 'lowercase' ? ' selected' : ''}>lowercase</option>
						<option value="capitalize"${p.text_transform === 'capitalize' ? ' selected' : ''}>capitalize</option>
					</select>
				</div>
			</div>
			${axesHtml}
		`;
	}

	function renderTierSwitcherHtml() {
		const tiers = [
			{ id: 'default', label: T.tier_default },
			{ id: 'desktop', label: T.tier_desktop },
			{ id: 'tablet', label: T.tier_tablet },
			{ id: 'mobile', label: T.tier_mobile }
		];
		return '<div class="khattat-tier-bar">' + tiers.map(function (t) {
			return '<button type="button" class="khattat-tier-btn' + (app.activeTier === t.id ? ' is-active' : '') + '" data-tier="' + t.id + '">' + esc(t.label) + '</button>';
		}).join('') + '</div>';
	}

	function renderInlinePreviewCardHtml() {
		const sample = getSampleText();
		return `
			<aside class="khattat-inline-preview-card">
				<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
					<strong style="font-size:13px;">${esc(T.inline_preview_title)}</strong>
					<span class="khattat-badge khattat-badge-version">${esc(T['tier_' + app.activeTier] || app.activeTier)}</span>
				</div>
				<div id="khattat-inline-surface" class="khattat-preview-surface">
					<h1>H1 — ${esc(app.state.is_rtl ? 'عنوان اصلی صفحه در خطاط' : 'Primary Page Heading')}</h1>
					<h2>H2 — ${esc(app.state.is_rtl ? 'زیرعنوان بخش محتوا' : 'Section Subheading')}</h2>
					<h3>H3 — ${esc(app.state.is_rtl ? 'تیتر سطح سوم' : 'Tertiary Heading')}</h3>
					<p>${esc(sample)}</p>
					<p><a href="#preview-link" class="kp-link" onclick="return false;">${esc(app.state.is_rtl ? 'نمونه لینک تعاملی در متن' : 'Interactive Sample Link')}</a></p>
					<blockquote class="kp-quote" style="border-inline-start:3px solid #dcdcde;padding-inline-start:10px;margin:10px 0;">
						${esc(app.state.is_rtl ? 'نقل‌قول نمونه برای بررسی فاصله خطوط و سبک نوشتار.' : 'Sample blockquote to inspect line-height and style.')}
					</blockquote>
					<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px;">
						<button type="button" class="button kp-btn">${esc(app.state.is_rtl ? 'دکمه نمونه' : 'Sample Button')}</button>
						<input type="text" class="kp-input" style="max-width:150px;" value="${esc(app.state.is_rtl ? 'فیلد ورودی' : 'Input field')}" readonly />
					</div>
					<div class="khattat-preview-wc-box">
						<div class="kp-wc-title" style="font-weight:600;margin-bottom:4px;">${esc(app.state.is_rtl ? 'محصول نمونه فروشگاه ووکامرس' : 'Sample WooCommerce Product')}</div>
						<div>
							<span class="kp-wc-price" style="opacity:0.75;text-decoration:line-through;margin-inline-end:8px;">490,000</span>
							<ins class="kp-wc-sale" style="text-decoration:none;font-weight:600;">390,000</ins>
						</div>
					</div>
				</div>
			</aside>
		`;
	}

	/* --------------------------------------------------------------------------
	 * 6. Typography Manager (General, WooCommerce, Elementor & Gutenberg)
	 * -------------------------------------------------------------------------- */
	function renderTypography(container) {
		const groups = app.state.elements_groups || {};
		const curGroup = groups[app.typoGroup] || { elements: {} };
		const groupSettings = (app.state.settings.typography && app.state.settings.typography[app.typoGroup]) || {};

		const groupTabs = Object.keys(groups).map(function (gk) {
			const active = app.typoGroup === gk ? ' is-active' : '';
			return '<button type="button" class="khattat-subtab-btn' + active + '" data-tgroup="' + esc(gk) + '">' + esc(groups[gk].title) + '</button>';
		}).join('');

		const accordions = Object.keys(curGroup.elements).map(function (elKey) {
			const elMeta = curGroup.elements[elKey];
			const elRules = groupSettings[elKey] || {};
			const tierProps = elRules[app.activeTier] || {};
			const hasAnyConfig = Object.keys(elRules).some(function (t) { return elRules[t] && Object.keys(elRules[t]).length > 0; });
			const isOpen = app.openAccordion === elKey;

			return `
				<div class="khattat-element-accordion" data-elkey="${esc(elKey)}">
					<button type="button" class="khattat-element-header${hasAnyConfig ? ' is-configured' : ''}" data-toggle-acc="${esc(elKey)}">
						<span>${esc(elMeta.label)}</span>
						<span style="font-size:12px;color:#646970;">${tierProps.font_family ? esc(tierProps.font_family) + ' · ' : ''}${isOpen ? '−' : '+'}</span>
					</button>
					${isOpen ? `
						<div class="khattat-element-body">
							${renderTypographyControlsHtml(tierProps, 'typo_' + elKey)}
							<div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;">
								<code style="font-size:11px;color:#646970;" dir="ltr">${esc((elMeta.selectors || []).filter(Boolean).join(', ') || 'body')}</code>
								<button type="button" class="button-link khattat-btn-danger" data-clear-el="${esc(elKey)}">${esc(T.prop_clear_element)}</button>
							</div>
						</div>
					` : ''}
				</div>
			`;
		}).join('');

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header" style="margin-bottom:12px;">
					<h2 class="khattat-card-title">${esc(T.nav_typography)}</h2>
					${renderTierSwitcherHtml()}
				</div>
				<div class="khattat-subtabs" style="margin-bottom:0;border-bottom:0;padding-bottom:0;">
					${groupTabs}
				</div>
			</div>

			<div class="khattat-typo-workspace">
				<div>${accordions}</div>
				${renderInlinePreviewCardHtml()}
			</div>
		`;

		container.querySelectorAll('[data-tgroup]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				app.typoGroup = btn.getAttribute('data-tgroup');
				const firstKey = Object.keys((groups[app.typoGroup] || {}).elements || {})[0] || '';
				app.openAccordion = firstKey;
				renderTypography(container);
				updateInlinePreviewStyles();
			});
		});

		container.querySelectorAll('[data-tier]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				app.activeTier = btn.getAttribute('data-tier');
				renderTypography(container);
				updateInlinePreviewStyles();
			});
		});

		container.querySelectorAll('[data-toggle-acc]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const k = btn.getAttribute('data-toggle-acc');
				app.openAccordion = (app.openAccordion === k) ? '' : k;
				renderTypography(container);
				updateInlinePreviewStyles();
			});
		});

		// Bind property edits
		container.querySelectorAll('.khattat-element-accordion').forEach(function (acc) {
			const elKey = acc.getAttribute('data-elkey');
			const ensureSlot = function () {
				if (!app.state.settings.typography[app.typoGroup]) app.state.settings.typography[app.typoGroup] = {};
				if (!app.state.settings.typography[app.typoGroup][elKey]) app.state.settings.typography[app.typoGroup][elKey] = {};
				if (!app.state.settings.typography[app.typoGroup][elKey][app.activeTier]) {
					app.state.settings.typography[app.typoGroup][elKey][app.activeTier] = {};
				}
				return app.state.settings.typography[app.typoGroup][elKey][app.activeTier];
			};

			acc.querySelectorAll('[data-tprop]').forEach(function (ctrl) {
				const prop = ctrl.getAttribute('data-tprop');
				const evt = ctrl.tagName === 'SELECT' ? 'change' : 'input';
				ctrl.addEventListener(evt, function () {
					const slot = ensureSlot();
					if (ctrl.value.trim() === '') {
						delete slot[prop];
					} else {
						slot[prop] = ctrl.value;
					}
					markDirty(true);
					if (prop === 'font_family') {
						// Re-render to show/hide Variable Font axes sliders dynamically
						renderTypography(container);
					}
				});
			});

			acc.querySelectorAll('[data-axis-slider]').forEach(function (slider) {
				const ax = slider.getAttribute('data-axis-slider');
				const numInput = acc.querySelector('[data-prop-axis="' + ax + '"]');
				slider.addEventListener('input', function () {
					const slot = ensureSlot();
					if (!slot.variable_axes) slot.variable_axes = {};
					slot.variable_axes[ax] = Number(slider.value);
					if (numInput) numInput.value = slider.value;
					markDirty(true);
				});
			});

			acc.querySelectorAll('[data-prop-axis]').forEach(function (numInput) {
				const ax = numInput.getAttribute('data-prop-axis');
				const slider = acc.querySelector('[data-axis-slider="' + ax + '"]');
				numInput.addEventListener('input', function () {
					const slot = ensureSlot();
					if (!slot.variable_axes) slot.variable_axes = {};
					if (numInput.value === '') {
						delete slot.variable_axes[ax];
					} else {
						slot.variable_axes[ax] = Number(numInput.value);
						if (slider) slider.value = numInput.value;
					}
					markDirty(true);
				});
			});

			const clearBtn = acc.querySelector('[data-clear-el]');
			if (clearBtn) {
				clearBtn.addEventListener('click', function () {
					if (app.state.settings.typography[app.typoGroup] && app.state.settings.typography[app.typoGroup][elKey]) {
						delete app.state.settings.typography[app.typoGroup][elKey][app.activeTier];
						markDirty(true);
						renderTypography(container);
					}
				});
			}
		});
	}

	/* --------------------------------------------------------------------------
	 * 7. Dedicated Color System (HEX, RGB, RGBA + Native Picker)
	 * -------------------------------------------------------------------------- */
	function toHexForPicker(val) {
		if (!val) return '#2271b1';
		const v = String(val).trim();
		if (/^#[0-9a-fA-F]{6}$/.test(v)) return v;
		if (/^#[0-9a-fA-F]{3}$/.test(v)) {
			return '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
		}
		return '#2271b1';
	}

	function renderColorFieldHtml(label, value, dataAttr, dataKey) {
		return `
			<div class="khattat-field">
				<label>${esc(label)}</label>
				<div class="khattat-color-control">
					<input type="color" class="khattat-color-swatch" value="${esc(toHexForPicker(value))}" data-swatch-for="${esc(dataKey)}" />
					<input type="text" class="khattat-color-text" value="${esc(value || '')}" placeholder="${esc(T.color_placeholder)}" ${dataAttr}="${esc(dataKey)}" />
					<button type="button" class="button button-small" data-clear-color="${esc(dataKey)}">${esc(T.color_clear)}</button>
				</div>
			</div>
		`;
	}

	function renderColors(container) {
		const schema = app.state.color_schema || {};
		const colors = app.state.settings.colors || {};

		const cards = Object.keys(schema).map(function (groupKey) {
			const group = schema[groupKey];
			const fieldsHtml = Object.keys(group.fields || {}).map(function (ckey) {
				return renderColorFieldHtml(group.fields[ckey], colors[ckey] || '', 'data-ckey', ckey);
			}).join('');

			return `
				<div class="khattat-card">
					<div class="khattat-card-header">
						<h3 class="khattat-card-title">${esc(group.title)}</h3>
					</div>
					<div class="khattat-color-grid">${fieldsHtml}</div>
				</div>
			`;
		}).join('');

		container.innerHTML = `
			<div class="khattat-typo-workspace">
				<div>${cards}</div>
				${renderInlinePreviewCardHtml()}
			</div>
		`;

		container.querySelectorAll('[data-ckey]').forEach(function (txt) {
			const key = txt.getAttribute('data-ckey');
			const swatch = container.querySelector('[data-swatch-for="' + key + '"]');

			txt.addEventListener('input', function () {
				app.state.settings.colors[key] = txt.value.trim();
				if (/^#[0-9a-fA-F]{6}$/.test(txt.value.trim()) && swatch) {
					swatch.value = txt.value.trim();
				}
				markDirty(true);
			});

			if (swatch) {
				swatch.addEventListener('input', function () {
					txt.value = swatch.value;
					app.state.settings.colors[key] = swatch.value;
					markDirty(true);
				});
			}
		});

		container.querySelectorAll('[data-clear-color]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const key = btn.getAttribute('data-clear-color');
				app.state.settings.colors[key] = '';
				const txt = container.querySelector('[data-ckey="' + key + '"]');
				if (txt) txt.value = '';
				markDirty(true);
			});
		});
	}

	/* --------------------------------------------------------------------------
	 * 8. Custom CSS Selectors (Normal, Hover, Focus + Responsive Typography)
	 * -------------------------------------------------------------------------- */
	function renderCustomSelectors(container) {
		const list = app.state.settings.custom_selectors || [];
		const sample = getSampleText();

		const itemsHtml = !list.length
			? '<div class="khattat-card"><p class="khattat-card-desc">' + esc(T.cs_empty) + '</p></div>'
			: list.map(function (item, idx) {
				const tierTypo = (item.typography && item.typography[app.activeTier]) || {};
				const norm = item.colors || {};
				const hov = item.hover || {};
				const foc = item.focus || {};

				return `
					<div class="khattat-card" data-cs-idx="${idx}">
						<div class="khattat-card-header">
							<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;flex:1;">
								<label style="display:inline-flex;align-items:center;gap:6px;font-weight:600;">
									<input type="checkbox" class="kcs-enabled" ${item.enabled !== false ? 'checked' : ''} />
									<span>${esc(item.enabled !== false ? T.cs_enabled : T.cs_disabled)}</span>
								</label>
								<input type="text" class="kcs-label" placeholder="${esc(T.cs_label_field)}" value="${esc(item.label || '')}" style="max-width:210px;" />
								<input type="text" class="kcs-selector" dir="ltr" placeholder="${esc(T.cs_selector_field)}" value="${esc(item.selector || '')}" style="flex:1;min-width:220px;font-family:Consolas,monospace;" />
							</div>
							<button type="button" class="button button-small khattat-btn-danger kcs-delete">${esc(T.btn_delete)}</button>
						</div>

						${renderTypographyControlsHtml(tierTypo, 'cs_' + idx)}

						<div style="margin-top:16px;padding-top:14px;border-top:1px solid #f0f0f1;">
							<strong style="font-size:12.5px;display:block;margin-bottom:8px;">${esc(T.cs_state_normal)}</strong>
							<div class="khattat-color-grid">
								${renderColorFieldHtml(T.cs_text_color, norm.color, 'data-cs-norm', 'color_' + idx)}
								${renderColorFieldHtml(T.cs_bg_color, norm.background_color, 'data-cs-norm', 'background_color_' + idx)}
								${renderColorFieldHtml(T.cs_border_color, norm.border_color, 'data-cs-norm', 'border_color_' + idx)}
							</div>
						</div>

						<div style="margin-top:14px;padding-top:14px;border-top:1px solid #f0f0f1;">
							<strong style="font-size:12.5px;display:block;margin-bottom:8px;">${esc(T.cs_state_hover)}</strong>
							<div class="khattat-color-grid">
								${renderColorFieldHtml(T.cs_text_color, hov.color, 'data-cs-hov', 'hcolor_' + idx)}
								${renderColorFieldHtml(T.cs_bg_color, hov.background_color, 'data-cs-hov', 'hbackground_color_' + idx)}
								${renderColorFieldHtml(T.cs_border_color, hov.border_color, 'data-cs-hov', 'hborder_color_' + idx)}
							</div>
						</div>

						<div style="margin-top:14px;padding-top:14px;border-top:1px solid #f0f0f1;">
							<strong style="font-size:12.5px;display:block;margin-bottom:8px;">${esc(T.cs_state_focus)}</strong>
							<div class="khattat-color-grid">
								${renderColorFieldHtml(T.cs_text_color, foc.color, 'data-cs-foc', 'fcolor_' + idx)}
								${renderColorFieldHtml(T.cs_bg_color, foc.background_color, 'data-cs-foc', 'fbackground_color_' + idx)}
								${renderColorFieldHtml(T.cs_border_color, foc.border_color, 'data-cs-foc', 'fborder_color_' + idx)}
							</div>
						</div>

						<div style="margin-top:14px;">
							<div style="font-size:12px;color:#646970;margin-bottom:6px;">${esc(T.cs_preview_hint)}</div>
							<div id="khattat-cs-preview-${idx}" tabindex="0" class="khattat-preview-box" style="cursor:pointer;outline:none;">
								${esc(item.preview_text || sample)}
							</div>
						</div>
					</div>
				`;
			}).join('');

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header" style="margin-bottom:0;border-bottom:0;padding-bottom:0;">
					<div>
						<h2 class="khattat-card-title">${esc(T.cs_title)}</h2>
						<p class="khattat-card-desc">${esc(T.cs_desc)}</p>
					</div>
					<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
						${renderTierSwitcherHtml()}
						<button type="button" id="kcs-add-btn" class="button button-primary">${esc(T.cs_add_new)}</button>
					</div>
				</div>
			</div>
			${itemsHtml}
		`;

		container.querySelectorAll('[data-tier]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				app.activeTier = btn.getAttribute('data-tier');
				renderCustomSelectors(container);
				updateInlinePreviewStyles();
			});
		});

		document.getElementById('kcs-add-btn').addEventListener('click', function () {
			if (!Array.isArray(app.state.settings.custom_selectors)) {
				app.state.settings.custom_selectors = [];
			}
			app.state.settings.custom_selectors.unshift({
				id: 'cs_' + Date.now(),
				label: '',
				selector: '.my-custom-element',
				enabled: true,
				preview_text: '',
				typography: { default: {} },
				colors: {},
				hover: {},
				focus: {}
			});
			markDirty(true);
			renderCustomSelectors(container);
		});

		container.querySelectorAll('[data-cs-idx]').forEach(function (card) {
			const idx = Number(card.getAttribute('data-cs-idx'));
			const item = app.state.settings.custom_selectors[idx];
			if (!item) return;

			card.querySelector('.kcs-enabled').addEventListener('change', function (e) {
				item.enabled = e.target.checked;
				markDirty(true);
				renderCustomSelectors(container);
			});

			card.querySelector('.kcs-label').addEventListener('input', function (e) {
				item.label = e.target.value;
				markDirty(true);
			});

			card.querySelector('.kcs-selector').addEventListener('input', function (e) {
				item.selector = e.target.value;
				markDirty(true);
			});

			card.querySelector('.kcs-delete').addEventListener('click', function () {
				app.state.settings.custom_selectors.splice(idx, 1);
				markDirty(true);
				renderCustomSelectors(container);
			});

			const ensureTypo = function () {
				if (!item.typography) item.typography = {};
				if (!item.typography[app.activeTier]) item.typography[app.activeTier] = {};
				return item.typography[app.activeTier];
			};

			card.querySelectorAll('[data-tprop]').forEach(function (ctrl) {
				const prop = ctrl.getAttribute('data-tprop');
				ctrl.addEventListener(ctrl.tagName === 'SELECT' ? 'change' : 'input', function () {
					const slot = ensureTypo();
					if (ctrl.value.trim() === '') delete slot[prop];
					else slot[prop] = ctrl.value;
					markDirty(true);
					if (prop === 'font_family') renderCustomSelectors(container);
				});
			});

			card.querySelectorAll('[data-axis-slider]').forEach(function (slider) {
				const ax = slider.getAttribute('data-axis-slider');
				const numInput = card.querySelector('[data-prop-axis="' + ax + '"]');
				slider.addEventListener('input', function () {
					const slot = ensureTypo();
					if (!slot.variable_axes) slot.variable_axes = {};
					slot.variable_axes[ax] = Number(slider.value);
					if (numInput) numInput.value = slider.value;
					markDirty(true);
				});
			});

			const bindStateColor = function (attrName, stateSlotName, stripPrefix) {
				if (!item[stateSlotName]) item[stateSlotName] = {};
				card.querySelectorAll('[' + attrName + ']').forEach(function (txt) {
					const rawKey = txt.getAttribute(attrName);
					const propKey = rawKey.replace(new RegExp('^' + stripPrefix), '').replace(/_\d+$/, '');
					const swatch = card.querySelector('[data-swatch-for="' + rawKey + '"]');
					const clearBtn = card.querySelector('[data-clear-color="' + rawKey + '"]');

					txt.addEventListener('input', function () {
						item[stateSlotName][propKey] = txt.value.trim();
						markDirty(true);
					});
					if (swatch) {
						swatch.addEventListener('input', function () {
							txt.value = swatch.value;
							item[stateSlotName][propKey] = swatch.value;
							markDirty(true);
						});
					}
					if (clearBtn) {
						clearBtn.addEventListener('click', function () {
							txt.value = '';
							delete item[stateSlotName][propKey];
							markDirty(true);
						});
					}
				});
			};

			bindStateColor('data-cs-norm', 'colors', '');
			bindStateColor('data-cs-hov', 'hover', 'h');
			bindStateColor('data-cs-foc', 'focus', 'f');
		});
	}

	/* --------------------------------------------------------------------------
	 * 9. Responsive Settings
	 * -------------------------------------------------------------------------- */
	function renderResponsive(container) {
		const bp = app.state.settings.responsive || { mobile_max: 767, tablet_min: 768, tablet_max: 1024, desktop_min: 1025 };

		// Summarize all elements with active responsive overrides
		const summaryRows = [];
		const groups = app.state.elements_groups || {};
		['general', 'woocommerce', 'builders'].forEach(function (gKey) {
			const gRules = (app.state.settings.typography && app.state.settings.typography[gKey]) || {};
			Object.keys(gRules).forEach(function (elKey) {
				const r = gRules[elKey];
				const tiersSet = ['default', 'desktop', 'tablet', 'mobile'].filter(function (t) {
					return r[t] && Object.keys(r[t]).length > 0;
				});
				if (tiersSet.length) {
					const label = (groups[gKey] && groups[gKey].elements && groups[gKey].elements[elKey])
						? groups[gKey].elements[elKey].label
						: elKey;
					summaryRows.push(`
						<tr>
							<td>${esc(label)}</td>
							<td dir="ltr">${esc((r.default && r.default.font_size) || '—')}</td>
							<td dir="ltr">${esc((r.desktop && r.desktop.font_size) || '(Default)')}</td>
							<td dir="ltr">${esc((r.tablet && r.tablet.font_size) || '(Default)')}</td>
							<td dir="ltr">${esc((r.mobile && r.mobile.font_size) || '(Default)')}</td>
						</tr>
					`);
				}
			});
		});

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<div>
						<h2 class="khattat-card-title">${esc(T.resp_title)}</h2>
						<p class="khattat-card-desc">${esc(T.resp_desc)}</p>
					</div>
				</div>

				<div class="khattat-form-grid">
					<div class="khattat-field">
						<label>${esc(T.resp_mobile_max)}</label>
						<input type="number" id="kresp-mobile-max" min="320" max="959" value="${Number(bp.mobile_max)}" dir="ltr" />
					</div>
					<div class="khattat-field">
						<label>${esc(T.resp_tablet_range)}</label>
						<input type="number" id="kresp-tablet-max" min="600" max="1600" value="${Number(bp.tablet_max)}" dir="ltr" />
					</div>
					<div class="khattat-field">
						<label>${esc(T.resp_desktop_min)}</label>
						<input type="text" id="kresp-desktop-preview" readonly value=">= ${Number(bp.tablet_max) + 1}px" dir="ltr" style="background:#f6f7f7;" />
					</div>
				</div>

				<div class="khattat-info-alert" dir="ltr">
					<div><strong>Default:</strong> All screens (base rules)</div>
					<div><strong>Desktop:</strong> <code>@media (min-width: ${Number(bp.tablet_max) + 1}px)</code></div>
					<div><strong>Tablet:</strong> <code>@media (min-width: ${Number(bp.mobile_max) + 1}px) and (max-width: ${Number(bp.tablet_max)}px)</code></div>
					<div><strong>Mobile:</strong> <code>@media (max-width: ${Number(bp.mobile_max)}px)</code></div>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.resp_active_rules)}</h3>
				</div>
				<div class="khattat-table-wrap">
					<table class="khattat-table">
						<thead>
							<tr>
								<th>${esc(T.col_element)}</th>
								<th>${esc(T.col_default_size)}</th>
								<th>${esc(T.col_desktop_size)}</th>
								<th>${esc(T.col_tablet_size)}</th>
								<th>${esc(T.col_mobile_size)}</th>
							</tr>
						</thead>
						<tbody>${summaryRows.length ? summaryRows.join('') : '<tr><td colspan="5">—</td></tr>'}</tbody>
					</table>
				</div>
			</div>
		`;

		const syncBp = function () {
			let mMax = Math.max(320, Math.min(959, Number(document.getElementById('kresp-mobile-max').value) || 767));
			let tMax = Math.max(mMax + 2, Math.min(1600, Number(document.getElementById('kresp-tablet-max').value) || 1024));
			app.state.settings.responsive = {
				mobile_max: mMax,
				tablet_min: mMax + 1,
				tablet_max: tMax,
				desktop_min: tMax + 1
			};
			markDirty(true);
			renderResponsive(container);
		};

		document.getElementById('kresp-mobile-max').addEventListener('change', syncBp);
		document.getElementById('kresp-tablet-max').addEventListener('change', syncBp);
	}

	/* --------------------------------------------------------------------------
	 * 10. Performance & Cache
	 * -------------------------------------------------------------------------- */
	function renderPerformance(container) {
		const perf = app.state.settings.performance || {};
		const cs = app.state.cache_status || {};

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<h2 class="khattat-card-title">${esc(T.perf_title)}</h2>
				</div>

				<label class="khattat-checkbox-row">
					<input type="checkbox" id="kperf-cache-file" ${perf.cache_css_file !== false ? 'checked' : ''} />
					<span>${esc(T.perf_cache_file)}</span>
				</label>

				<label class="khattat-checkbox-row">
					<input type="checkbox" id="kperf-minify" ${perf.minify_css !== false ? 'checked' : ''} />
					<span>${esc(T.perf_minify)}</span>
				</label>

				<label class="khattat-checkbox-row">
					<input type="checkbox" id="kperf-only-used" ${perf.load_only_used !== false ? 'checked' : ''} />
					<span>${esc(T.perf_only_used)}</span>
				</label>

				<div class="khattat-field" style="max-width:280px;margin-top:14px;">
					<label>${esc(T.perf_font_display)}</label>
					<select id="kperf-display" dir="ltr">
						<option value="swap"${perf.font_display === 'swap' ? ' selected' : ''}>swap (Recommended)</option>
						<option value="auto"${perf.font_display === 'auto' ? ' selected' : ''}>auto</option>
						<option value="block"${perf.font_display === 'block' ? ' selected' : ''}>block</option>
						<option value="fallback"${perf.font_display === 'fallback' ? ' selected' : ''}>fallback</option>
						<option value="optional"${perf.font_display === 'optional' ? ' selected' : ''}>optional</option>
					</select>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.perf_status_card)}</h3>
					<button type="button" id="kperf-purge-btn" class="button button-secondary">${esc(T.perf_purge_btn)}</button>
				</div>
				<table class="khattat-table">
					<tbody>
						<tr>
							<th style="width:220px;">${esc(T.perf_file_status)}</th>
							<td>
								<span class="khattat-badge ${cs.file_exists ? 'khattat-badge-free' : 'khattat-badge-muted'}">
									${esc(cs.file_exists ? T.perf_file_ready : T.perf_file_empty)}
								</span>
								<code dir="ltr" style="margin-inline-start:8px;">${esc(cs.file_path_rel || '')}</code>
								(${esc(formatBytes(cs.file_size || 0))})
							</td>
						</tr>
						<tr>
							<th>${esc(T.perf_last_built)}</th>
							<td dir="ltr">${esc(cs.generated_at || '—')} ${cs.hash ? '(ver: ' + esc(cs.hash) + ')' : ''}</td>
						</tr>
						<tr>
							<th>${esc(T.perf_active_families)}</th>
							<td>${(cs.used_families && cs.used_families.length) ? esc(cs.used_families.join(', ')) : '—'}</td>
						</tr>
						<tr>
							<th>${esc(T.perf_preload_count)}</th>
							<td>${Number(cs.preload_count || 0)}</td>
						</tr>
					</tbody>
				</table>
			</div>
		`;

		document.getElementById('kperf-cache-file').addEventListener('change', function (e) {
			app.state.settings.performance.cache_css_file = e.target.checked;
			markDirty(true);
		});
		document.getElementById('kperf-minify').addEventListener('change', function (e) {
			app.state.settings.performance.minify_css = e.target.checked;
			markDirty(true);
		});
		document.getElementById('kperf-only-used').addEventListener('change', function (e) {
			app.state.settings.performance.load_only_used = e.target.checked;
			markDirty(true);
		});
		document.getElementById('kperf-display').addEventListener('change', function (e) {
			app.state.settings.performance.font_display = e.target.value;
			markDirty(true);
		});

		document.getElementById('kperf-purge-btn').addEventListener('click', async function (e) {
			const btn = e.currentTarget;
			btn.disabled = true;
			btn.textContent = T.perf_purging;
			try {
				const res = await apiFetch('/cache/purge', { method: 'POST' });
				app.state.cache_status = res.cache_status;
				renderPerformance(container);
				notify(res.message);
			} catch (err) {
				notify(err.message, 'error');
				btn.disabled = false;
				btn.textContent = T.perf_purge_btn;
			}
		});
	}

	/* --------------------------------------------------------------------------
	 * 11. General Settings (Language Switch, Export, Import, Reset, Data Policy)
	 * -------------------------------------------------------------------------- */
	function renderGeneral(container) {
		const gen = app.state.settings.general || {};

		container.innerHTML = `
			<div class="khattat-card">
				<div class="khattat-card-header">
					<h2 class="khattat-card-title">${esc(T.nav_general)}</h2>
				</div>

				<div class="khattat-form-grid" style="margin-bottom:14px;">
					<div class="khattat-field">
						<label>${esc(T.gen_language)}</label>
						<select id="kgen-language">
							<option value="fa_IR"${gen.language === 'fa_IR' ? ' selected' : ''}>${esc(T.gen_lang_fa)}</option>
							<option value="en_US"${gen.language === 'en_US' ? ' selected' : ''}>${esc(T.gen_lang_en)}</option>
						</select>
					</div>
				</div>

				<label class="khattat-checkbox-row">
					<input type="checkbox" id="kgen-enable-fe" ${gen.enable_frontend !== false ? 'checked' : ''} />
					<span>${esc(T.gen_enable_frontend)}</span>
				</label>

				<div class="khattat-form-grid" style="margin-top:14px;">
					<div class="khattat-field">
						<label>${esc(T.gen_sample_fa)}</label>
						<input type="text" id="kgen-sample-fa" dir="rtl" value="${esc(gen.preview_sample_fa || '')}" />
					</div>
					<div class="khattat-field">
						<label>${esc(T.gen_sample_en)}</label>
						<input type="text" id="kgen-sample-en" dir="ltr" value="${esc(gen.preview_sample_en || '')}" />
					</div>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.gen_backup_title)}</h3>
				</div>
				<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
					<button type="button" id="kgen-export-btn" class="button button-secondary">${esc(T.gen_export_btn)}</button>
					<label class="button button-secondary" style="margin:0;">
						<span>${esc(T.gen_import_btn)}</span>
						<input type="file" id="kgen-import-file" accept=".json,application/json" hidden />
					</label>
					<button type="button" id="kgen-reset-btn" class="button khattat-btn-danger">${esc(T.gen_reset_btn)}</button>
				</div>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.gen_uninstall_title)}</h3>
				</div>
				<label class="khattat-checkbox-row">
					<input type="checkbox" id="kgen-uninstall-del" ${gen.delete_data_on_uninstall ? 'checked' : ''} />
					<span>${esc(T.gen_uninstall_label)}</span>
				</label>
				<p class="khattat-card-desc">${esc(T.gen_uninstall_hint)}</p>
			</div>

			<div class="khattat-card">
				<div class="khattat-card-header">
					<h3 class="khattat-card-title">${esc(T.dash_about_title)}</h3>
				</div>
				<p class="khattat-card-desc">
					<strong>Khattat (خطاط)</strong> v${esc(app.state.version)} — ${esc(T.by_developer)} (<a href="https://dev.aandsglobal.com" target="_blank" rel="noopener noreferrer">https://dev.aandsglobal.com</a> · <a href="https://github.com/aandsdev/khattat" target="_blank" rel="noopener noreferrer">GitHub</a>)
				</p>
			</div>
		`;

		document.getElementById('kgen-language').addEventListener('change', function (e) {
			app.state.settings.general.language = e.target.value;
			markDirty(true);
		});
		document.getElementById('kgen-enable-fe').addEventListener('change', function (e) {
			app.state.settings.general.enable_frontend = e.target.checked;
			markDirty(true);
		});
		document.getElementById('kgen-sample-fa').addEventListener('input', function (e) {
			app.state.settings.general.preview_sample_fa = e.target.value;
			markDirty(true);
		});
		document.getElementById('kgen-sample-en').addEventListener('input', function (e) {
			app.state.settings.general.preview_sample_en = e.target.value;
			markDirty(true);
		});
		document.getElementById('kgen-uninstall-del').addEventListener('change', function (e) {
			app.state.settings.general.delete_data_on_uninstall = e.target.checked;
			markDirty(true);
		});

		// Export JSON
		document.getElementById('kgen-export-btn').addEventListener('click', async function () {
			try {
				const pkg = await apiFetch('/settings/export');
				const blob = new Blob([JSON.stringify(pkg, null, 2)], { type: 'application/json' });
				const url = URL.createObjectURL(blob);
				const a = document.createElement('a');
				a.href = url;
				a.download = 'khattat-settings-' + new Date().toISOString().slice(0, 10) + '.json';
				document.body.appendChild(a);
				a.click();
				a.remove();
				URL.revokeObjectURL(url);
			} catch (err) {
				notify(err.message, 'error');
			}
		});

		// Import JSON
		document.getElementById('kgen-import-file').addEventListener('change', async function (e) {
			const file = e.target.files && e.target.files[0];
			if (!file) return;
			try {
				const text = await file.text();
				const parsed = JSON.parse(text);
				const res = await apiFetch('/settings/import', {
					method: 'POST',
					body: parsed
				});
				app.state.settings = res.settings;
				app.state.fonts = res.fonts;
				app.state.cache_status = res.cache_status;
				markDirty(false);
				refreshAdminFontFaces();
				notify(res.message);
				window.location.reload();
			} catch (err) {
				notify(err.message, 'error');
			}
		});

		// Reset All Settings
		document.getElementById('kgen-reset-btn').addEventListener('click', function () {
			openModal(T.gen_reset_btn, '<p>' + esc(T.gen_reset_confirm) + '</p>', [
				{ label: T.btn_cancel, className: 'button', onClick: closeModal },
				{
					label: T.gen_reset_btn,
					className: 'button button-primary',
					onClick: async function (btn) {
						btn.disabled = true;
						try {
							const res = await apiFetch('/settings/reset', { method: 'POST' });
							app.state.settings = res.settings;
							app.state.fonts = res.fonts;
							app.state.cache_status = res.cache_status;
							markDirty(false);
							closeModal();
							renderMainPanel();
							notify(res.message);
						} catch (err) {
							notify(err.message, 'error');
							btn.disabled = false;
						}
					}
				}
			]);
		});
	}

	/* --------------------------------------------------------------------------
	 * Global Save & Separate Frontend Live Preview Actions
	 * -------------------------------------------------------------------------- */
	async function handleGlobalSave() {
		const btn = document.getElementById('khattat-btn-save-global');
		if (!btn) return;

		btn.disabled = true;
		btn.textContent = T.saving;

		try {
			const res = await apiFetch('/settings', {
				method: 'POST',
				body: { settings: app.state.settings }
			});
			app.state.settings = res.settings;
			app.state.fonts = res.fonts;
			app.state.cache_status = res.cache_status;
			markDirty(false);

			if (res.language_changed) {
				window.location.reload();
				return;
			}

			renderMainPanel();
			notify(res.message);
		} catch (err) {
			notify(err.message, 'error');
		} finally {
			btn.disabled = false;
			btn.textContent = T.save_changes;
		}
	}

	async function handleOpenLivePreview() {
		const btn = document.getElementById('khattat-btn-live-preview');
		if (!btn) return;

		const orig = btn.textContent;
		btn.disabled = true;
		btn.textContent = T.opening_preview;

		try {
			const res = await apiFetch('/preview/draft', {
				method: 'POST',
				body: { settings: app.state.settings }
			});
			if (res && res.preview_url) {
				app.state.preview_url = res.preview_url;
				window.open(res.preview_url, 'khattat_live_preview_window');
			}
		} catch (err) {
			notify(err.message, 'error');
		} finally {
			btn.disabled = false;
			btn.textContent = orig;
		}
	}

	/* --------------------------------------------------------------------------
	 * Bootstrap
	 * -------------------------------------------------------------------------- */
	function boot() {
		const saveBtn = document.getElementById('khattat-btn-save-global');
		if (saveBtn) saveBtn.addEventListener('click', handleGlobalSave);

		const prevBtn = document.getElementById('khattat-btn-live-preview');
		if (prevBtn) prevBtn.addEventListener('click', handleOpenLivePreview);

		const closeBtn = document.getElementById('khattat-modal-close');
		if (closeBtn) closeBtn.addEventListener('click', closeModal);

		const backdrop = document.getElementById('khattat-modal-backdrop');
		if (backdrop) {
			backdrop.addEventListener('click', function (e) {
				if (e.target === backdrop) closeModal();
			});
		}

		refreshAdminFontFaces();
		renderSidebar();
		renderMainPanel();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
