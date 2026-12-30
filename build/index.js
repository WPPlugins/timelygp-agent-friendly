"use strict";
(() => {
  // admin-ui/api.ts
  function getConfig() {
    if (window.TIMELYGP_AGENT_FRIENDLY_ADMIN) {
      return window.TIMELYGP_AGENT_FRIENDLY_ADMIN;
    }
    return {
      restRoot: "/wp-json/timelygp-agent-friendly/v1",
      nonce: "",
      homeUrl: window.location.origin + "/",
      version: "0.1.0",
      apiVersion: "1.0.0",
      initialView: "dashboard",
      disclaimer: "This is TimelyGP Agent Friendly's own technical checklist \u2014 not a Google or AI platform ranking."
    };
  }
  async function requestJson(path, method = "GET", body) {
    const cfg = getConfig();
    const base = cfg.restRoot.replace(/\/$/, "");
    const res = await fetch(`${base}${path}`, {
      method,
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": cfg.nonce
      },
      body: body !== void 0 ? JSON.stringify(body) : void 0
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      const errMessage = typeof data?.message === "string" ? data.message : `Request failed with HTTP ${res.status}`;
      throw new Error(errMessage);
    }
    return data;
  }
  var timelygpAgentFriendlyApi = {
    config: getConfig,
    fetchLatestAudit() {
      return requestJson("/audit/latest");
    },
    runAudit(urls) {
      return requestJson("/audit/run", "POST", { urls });
    },
    fetchSettings() {
      return requestJson("/settings");
    },
    saveSettings(settings) {
      return requestJson("/settings", "POST", settings);
    },
    fetchConflicts() {
      return requestJson("/conflicts");
    },
    previewFix(type, settings) {
      return requestJson("/fix/preview", "POST", { type, settings });
    },
    applyFix(payload) {
      return requestJson("/fix/apply", "POST", payload);
    },
    generatePrompt(checkId, targetUrl) {
      return requestJson("/prompt/generate", "POST", {
        check_id: checkId ?? null,
        target_url: targetUrl ?? null
      });
    }
  };

  // admin-ui/components/ScoreCard.tsx
  function ScoreCard({ snapshot, defaultDisclaimer, scanning, onRunQuickScan }) {
    const scoreData = snapshot?.score ?? null;
    const overall = scoreData?.overall_score ?? null;
    const pct = overall !== null ? Math.max(0, Math.min(100, overall)) : 0;
    const ringColor = overall === null ? "#cbd5e1" : scoreData?.cap_applied || overall <= 59 ? "#d97706" : "#0d9488";
    const ringStyle = {
      background: `conic-gradient(${ringColor} 0% ${pct}%, #e2e8f0 ${pct}% 100%)`
    };
    const scoreAriaLabel = overall !== null ? wp.i18n.sprintf(
      /* translators: %d: numeric checklist score out of 100. */
      wp.i18n.__("TimelyGP Agent Friendly checklist score: %d", "timelygp-agent-friendly"),
      overall
    ) : wp.i18n.__("TimelyGP Agent Friendly checklist score: not scanned yet", "timelygp-agent-friendly");
    return /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card", style: { textAlign: "center" } }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-score-ring", style: ringStyle, role: "img", "aria-label": scoreAriaLabel }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-score-inner" }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-score-num" }, overall !== null ? String(overall) : "\u2014"), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-score-sub" }, scoreData ? wp.i18n.sprintf(
      /* translators: %s: active site profile code (BLOG, SAAS, WOOCOMMERCE). */
      wp.i18n.__("Profile: %s", "timelygp-agent-friendly"),
      scoreData.profile.toUpperCase()
    ) : wp.i18n.__("Not Scanned", "timelygp-agent-friendly")))), /* @__PURE__ */ wp.element.createElement("h2", { className: "ag-card-title", style: { marginBottom: "4px" } }, wp.i18n.__("TimelyGP Agent Friendly Checklist Score", "timelygp-agent-friendly")), scoreData ? /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", fontWeight: 600, color: "#334155", marginBottom: "6px" } }, scoreData.basis_label, scoreData.unmeasured_percent > 0 ? " " + wp.i18n.sprintf(
      /* translators: %d: percentage of applicable checklist weight that could not be measured. */
      wp.i18n.__("(%d%% weight unmeasured)", "timelygp-agent-friendly"),
      scoreData.unmeasured_percent
    ) : "") : /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#64748b", marginBottom: "8px" } }, wp.i18n.__(
      "Run a local scan to evaluate your site against TimelyGP Agent Friendly's deterministic checklist.",
      "timelygp-agent-friendly"
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-disclaimer" }, scoreData?.disclaimer ?? defaultDisclaimer), scoreData?.cap_status === "capped_at_59" && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-alert ag-alert-danger", style: { textAlign: "left", fontSize: "12.5px" } }, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.sprintf(
      /* translators: %s: comma-separated P0 check IDs. */
      wp.i18n.__("P0 Hard Cap 59 Active (%s):", "timelygp-agent-friendly"),
      scoreData.p0_failed_ids.join(", ")
    )), " ", wp.i18n.__(
      "If AI assistants cannot access your page or content only appears after JavaScript runs, they cannot read your site\u2014so the score stays at or below 59 until resolved.",
      "timelygp-agent-friendly"
    )), scoreData?.cap_status === "unknown" && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-alert ag-alert-warn", style: { textAlign: "left", fontSize: "12.5px" } }, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("Cap status unknown:", "timelygp-agent-friendly")), " ", wp.i18n.sprintf(
      /* translators: %s: comma-separated P0 check IDs. */
      wp.i18n.__("Core access/SSR check (%s) could not be measured via local loopback.", "timelygp-agent-friendly"),
      scoreData.p0_unmeasured_ids.join(", ")
    )), scoreData?.policy_note && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-alert ag-alert-warn", style: { textAlign: "left", fontSize: "12.5px" } }, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("Custom Policy:", "timelygp-agent-friendly")), " ", scoreData.policy_note), /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        type: "button",
        className: "ag-btn ag-btn-primary",
        style: { width: "100%", justifyContent: "center", marginBottom: "12px" },
        disabled: scanning,
        onClick: onRunQuickScan
      },
      scanning ? wp.i18n.__("Scanning Homepage\u2026", "timelygp-agent-friendly") : snapshot ? wp.i18n.__("Re-Scan Homepage Now", "timelygp-agent-friendly") : wp.i18n.__("Run First Local Scan", "timelygp-agent-friendly")
    ), scoreData && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-pillar-list" }, ["find", "read", "act", "pay"].map((key) => {
      const p = scoreData.pillars[key];
      return /* @__PURE__ */ wp.element.createElement("div", { key, className: "ag-pillar-row" }, /* @__PURE__ */ wp.element.createElement("span", null, p.label), /* @__PURE__ */ wp.element.createElement("strong", null, p.status === "not_applicable" ? wp.i18n.__("Not applicable", "timelygp-agent-friendly") : p.status === "not_measured" ? wp.i18n.__("Not measured", "timelygp-agent-friendly") : wp.i18n.sprintf(
        /* translators: 1: earned weight, 2: measured weight, 3: passed checks, 4: measured checks. */
        wp.i18n.__("%1$d/%2$d pts (%3$d/%4$d pass)", "timelygp-agent-friendly"),
        p.earned_weight,
        p.measured_weight,
        p.passed_checks,
        p.measured_checks
      )));
    }), /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        className: "ag-pillar-row",
        style: { borderTop: "1px dashed #cbd5e1", paddingTop: "7px", marginTop: "3px", color: "#64748b" }
      },
      /* @__PURE__ */ wp.element.createElement("span", null, wp.i18n.__("Emerging (Unscored)", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("span", null, "WebMCP \xB7 ARD \xB7 UCP")
    )));
  }

  // admin-ui/pages/DashboardPage.tsx
  function DashboardPage({
    snapshot,
    settings,
    resolvedProfile,
    knownBots,
    conflicts,
    robotsVerify,
    defaultDisclaimer,
    scanning,
    saving,
    onRunHomepageScan,
    onChangeSettings,
    onSaveSettings,
    onPreview,
    onCopyAllPrompts
  }) {
    const allBots = [
      ...knownBots.live_agents,
      ...knownBots.search_crawlers,
      ...knownBots.training_crawlers
    ];
    const failedCount = snapshot?.score.failed_checks ?? 0;
    const toggleCustomBot = (bot) => {
      const exists = settings.custom_blocked_bots.includes(bot);
      const next = exists ? settings.custom_blocked_bots.filter((b) => b !== bot) : [...settings.custom_blocked_bots, bot];
      onChangeSettings({ custom_blocked_bots: next });
    };
    return /* @__PURE__ */ wp.element.createElement("div", { className: "ag-layout-2col" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement(
      ScoreCard,
      {
        snapshot,
        defaultDisclaimer,
        scanning,
        onRunQuickScan: onRunHomepageScan
      }
    ), conflicts && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement("h3", { className: "ag-card-title" }, wp.i18n.__("Conflict Guard (Read-Only)", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#475569", marginBottom: "8px" } }, wp.i18n.__(
      "TimelyGP Agent Friendly never disables or edits other plugins. Detected environment:",
      "timelygp-agent-friendly"
    )), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", flexWrap: "wrap", gap: "6px", marginBottom: "8px" } }, /* @__PURE__ */ wp.element.createElement("span", { className: `ag-badge ${conflicts.coexistence_ok ? "ag-badge-pass" : "ag-badge-warn"}` }, conflicts.coexistence_ok ? wp.i18n.__("Co-existence OK", "timelygp-agent-friendly") : wp.i18n.__("Manual Check Needed", "timelygp-agent-friendly")), conflicts.woocommerce_active && /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-teal" }, "WooCommerce"), conflicts.cloudflare_detected && /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-teal" }, "Cloudflare"), conflicts.seo_plugins.map((p) => /* @__PURE__ */ wp.element.createElement("span", { key: p, className: "ag-badge ag-badge-neutral" }, p)), conflicts.cache_layers.map((c) => /* @__PURE__ */ wp.element.createElement("span", { key: c, className: "ag-badge ag-badge-neutral" }, c)), conflicts.page_builders.map((b) => /* @__PURE__ */ wp.element.createElement("span", { key: b, className: "ag-badge ag-badge-neutral" }, b))), conflicts.notices.map((n) => /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        key: n.code,
        className: `ag-alert ${n.level === "warning" ? "ag-alert-warn" : ""}`,
        style: { fontSize: "12.5px", padding: "9px 12px", marginBottom: "8px" }
      },
      n.message
    )))), /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        style: {
          display: "flex",
          justifyContent: "space-between",
          alignItems: "center",
          flexWrap: "wrap",
          gap: "10px",
          marginBottom: "14px"
        }
      },
      /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("h2", { className: "ag-card-title", style: { margin: 0 } }, wp.i18n.__("Safe Opt-In Controls & Quick Fixes", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#64748b" } }, wp.i18n.__(
        "All public outputs start turned OFF on fresh install until you explicitly enable and save them.",
        "timelygp-agent-friendly"
      ))),
      failedCount > 0 && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn ag-btn-dark", onClick: onCopyAllPrompts }, wp.i18n.sprintf(
        /* translators: %d: number of failed checks. */
        wp.i18n._n(
          "Copy AI Fix Prompt (%d failed check)",
          "Copy AI Fix Prompt (%d failed checks)",
          failedCount,
          "timelygp-agent-friendly"
        ),
        failedCount
      ))
    ), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-row" }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-head" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("1. Site Scoring Profile", "timelygp-agent-friendly")), " ", /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-teal" }, wp.i18n.sprintf(
      /* translators: %s: active site profile code. */
      wp.i18n.__("Active: %s", "timelygp-agent-friendly"),
      resolvedProfile.toUpperCase()
    )), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#475569", marginTop: "3px" } }, wp.i18n.__(
      "Adjusts checklist weights for Blog/Publisher, SaaS/Service, or WooCommerce stores.",
      "timelygp-agent-friendly"
    )))), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-field-grid" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("label", { className: "ag-label", htmlFor: "ag-site-profile" }, wp.i18n.__("Site Type", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement(
      "select",
      {
        id: "ag-site-profile",
        className: "ag-select",
        value: settings.site_profile,
        onChange: (e) => onChangeSettings({ site_profile: e.target.value })
      },
      /* @__PURE__ */ wp.element.createElement("option", { value: "auto" }, wp.i18n.sprintf(
        /* translators: %s: auto-detected site profile name. */
        wp.i18n.__("Auto-detect (%s)", "timelygp-agent-friendly"),
        resolvedProfile
      )),
      /* @__PURE__ */ wp.element.createElement("option", { value: "blog" }, wp.i18n.__("Blog / Publisher / Content", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("option", { value: "saas" }, wp.i18n.__("SaaS / Agency / Service Business", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("option", { value: "woocommerce" }, wp.i18n.__("WooCommerce Store", "timelygp-agent-friendly"))
    )), resolvedProfile === "saas" && /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", alignItems: "center", paddingTop: "18px" } }, /* @__PURE__ */ wp.element.createElement("label", { style: { fontSize: "12.5px", display: "flex", alignItems: "center", gap: "7px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.actionable_site_declared,
        onChange: (e) => onChangeSettings({ actionable_site_declared: e.target.checked })
      }
    ), wp.i18n.__(
      "Agents are expected to execute programmatic actions (enables MCP/CLI check AG-ACT-05)",
      "timelygp-agent-friendly"
    ))))), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-row" }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-head" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("2. AI Bot Access Policy (robots.txt)", "timelygp-agent-friendly")), " ", /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-teal" }, wp.i18n.__("Stable \xB7 Free", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#475569", marginTop: "3px" } }, wp.i18n.__(
      "Copies your site existing User-agent: * Allow/Disallow rules into every named bot group (RFC 9309 safe). Emits nothing if WordPress indexing is discouraged.",
      "timelygp-agent-friendly"
    ))), /* @__PURE__ */ wp.element.createElement("label", { style: { display: "flex", alignItems: "center", gap: "6px", fontWeight: 600, fontSize: "13px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.robots_enabled,
        onChange: (e) => onChangeSettings({ robots_enabled: e.target.checked })
      }
    ), wp.i18n.__("Enable", "timelygp-agent-friendly"))), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-field-grid" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("label", { className: "ag-label", htmlFor: "ag-bot-policy" }, wp.i18n.__("Bot Policy Choice", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement(
      "select",
      {
        id: "ag-bot-policy",
        className: "ag-select",
        value: settings.bot_policy,
        onChange: (e) => onChangeSettings({ bot_policy: e.target.value })
      },
      /* @__PURE__ */ wp.element.createElement("option", { value: "none" }, wp.i18n.__("Select a policy\u2026", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("option", { value: "open" }, wp.i18n.__("Open for AI (Allow live, search & training)", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("option", { value: "balanced_commerce" }, wp.i18n.__(
        "Balanced Commerce (Allow live & search; block training \u2014 business choice)",
        "timelygp-agent-friendly"
      )),
      /* @__PURE__ */ wp.element.createElement("option", { value: "strict_custom" }, wp.i18n.__("Strict / Custom Bot Selection", "timelygp-agent-friendly"))
    )), /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("label", { className: "ag-label", htmlFor: "ag-robots-mode" }, wp.i18n.__("Delivery Mode", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement(
      "select",
      {
        id: "ag-robots-mode",
        className: "ag-select",
        value: settings.robots_mode,
        onChange: (e) => onChangeSettings({ robots_mode: e.target.value })
      },
      /* @__PURE__ */ wp.element.createElement("option", { value: "suggest" }, wp.i18n.__("Suggest / Copy Only (Does not alter live robots.txt)", "timelygp-agent-friendly")),
      /* @__PURE__ */ wp.element.createElement("option", { value: "active" }, wp.i18n.__("Active Filter (Append via WordPress robots_txt hook)", "timelygp-agent-friendly"))
    ))), settings.bot_policy === "strict_custom" && /* @__PURE__ */ wp.element.createElement("div", { style: { marginTop: "12px" } }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-label" }, wp.i18n.__(
      "Select Bots to Disallow (Unchecked bots inherit User-agent: * rules):",
      "timelygp-agent-friendly"
    )), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", flexWrap: "wrap", gap: "10px", marginTop: "6px" } }, allBots.map((bot) => /* @__PURE__ */ wp.element.createElement("label", { key: bot, style: { fontSize: "12.5px", display: "inline-flex", alignItems: "center", gap: "5px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.custom_blocked_bots.includes(bot),
        onChange: () => toggleCustomBot(bot)
      }
    ), bot)))), /* @__PURE__ */ wp.element.createElement("div", { style: { marginTop: "10px", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "8px" } }, /* @__PURE__ */ wp.element.createElement("label", { style: { fontSize: "12.5px", display: "inline-flex", alignItems: "center", gap: "6px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.content_signal_enabled,
        onChange: (e) => onChangeSettings({ content_signal_enabled: e.target.checked })
      }
    ), wp.i18n.__("Include aligned Content-Signal header/comment", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn", onClick: () => onPreview("robots") }, wp.i18n.__("Preview robots.txt Output", "timelygp-agent-friendly"))), robotsVerify && /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        className: `ag-alert ${robotsVerify.marker_found ? "" : "ag-alert-warn"}`,
        style: { marginTop: "10px", marginBottom: 0, fontSize: "12.5px", padding: "8px 12px" }
      },
      robotsVerify.message
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-row" }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-head" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("3. /llms.txt Site Summary Index", "timelygp-agent-friendly")), " ", /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-teal" }, wp.i18n.__("Stable \xB7 Free", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#475569", marginTop: "3px" } }, wp.i18n.__(
      "Serves /llms.txt using a database-stored background cache (auto-purged on privacy, SEO noindex, or membership changes) only if another plugin or physical file does not already provide one. Filtered through PublicGate (logged-out user 0, fail-closed on supported membership/LMS plugins).",
      "timelygp-agent-friendly"
    ))), /* @__PURE__ */ wp.element.createElement("label", { style: { display: "flex", alignItems: "center", gap: "6px", fontWeight: 600, fontSize: "13px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.llms_enabled,
        onChange: (e) => onChangeSettings({ llms_enabled: e.target.checked })
      }
    ), wp.i18n.__("Enable", "timelygp-agent-friendly"))), /* @__PURE__ */ wp.element.createElement("div", { style: { marginTop: "10px", display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "8px" } }, /* @__PURE__ */ wp.element.createElement("label", { style: { fontSize: "12.5px", display: "inline-flex", alignItems: "center", gap: "6px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.link_headers_enabled,
        onChange: (e) => onChangeSettings({ link_headers_enabled: e.target.checked })
      }
    ), wp.i18n.__('Output <link rel="llms-txt"> discovery tag in HTML <head>', "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn", onClick: () => onPreview("llms") }, wp.i18n.__("Preview /llms.txt Output", "timelygp-agent-friendly")))), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-row", style: { background: "#f8fafc" } }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-head" }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("4. Same-URL Accept: text/markdown Negotiation", "timelygp-agent-friendly")), " ", /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-fail" }, wp.i18n.__("Permanently Disabled", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#475569", marginTop: "3px" } }, wp.i18n.__(
      "Serving Markdown on canonical HTML URLs risks poisoning page/CDN caches and showing raw Markdown to human visitors. On Cloudflare sites, use Cloudflare edge Markdown for Agents instead.",
      "timelygp-agent-friendly"
    ))))), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-control-row", style: { marginBottom: "16px" } }, /* @__PURE__ */ wp.element.createElement("label", { style: { fontSize: "13px", display: "flex", alignItems: "center", gap: "8px" } }, /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        type: "checkbox",
        checked: settings.delete_data_on_uninstall,
        onChange: (e) => onChangeSettings({ delete_data_on_uninstall: e.target.checked })
      }
    ), /* @__PURE__ */ wp.element.createElement("span", null, /* @__PURE__ */ wp.element.createElement("strong", null, wp.i18n.__("Clean Uninstall:", "timelygp-agent-friendly")), " ", wp.i18n.__(
      "Remove TimelyGP Agent Friendly audit history table and database options if the plugin is uninstalled (otherwise data is kept by default).",
      "timelygp-agent-friendly"
    )))), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", justifyContent: "flex-end" } }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn ag-btn-primary", disabled: saving, onClick: onSaveSettings }, saving ? wp.i18n.__("Saving & Verifying\u2026", "timelygp-agent-friendly") : wp.i18n.__("Save Settings", "timelygp-agent-friendly"))))));
  }

  // admin-ui/pages/AuditPage.tsx
  function AuditPage({
    snapshot,
    history,
    selectableUrls,
    homeUrl,
    scanning,
    applyingAction,
    onRunUrls,
    onApplyFix,
    onCopyPrompt
  }) {
    const [selectedUrls, setSelectedUrls] = wp.element.useState([homeUrl]);
    const [customUrl, setCustomUrl] = wp.element.useState("");
    const [statusFilter, setStatusFilter] = wp.element.useState("all");
    const toggleUrl = (url) => {
      setSelectedUrls((prev) => prev.includes(url) ? prev.filter((u) => u !== url) : [...prev, url]);
    };
    const handleAddCustomUrl = () => {
      const trimmed = customUrl.trim();
      if (!trimmed) {
        return;
      }
      if (!selectedUrls.includes(trimmed)) {
        setSelectedUrls((prev) => [...prev, trimmed]);
      }
      setCustomUrl("");
    };
    const checks = snapshot?.checks ?? [];
    const profile = snapshot?.score.profile ?? "blog";
    const filteredChecks = checks.filter((c) => statusFilter === "all" ? true : c.status === statusFilter);
    const failedCount = checks.filter((c) => c.status === "fail").length;
    const statusBadge = (status) => {
      if (status === "pass") {
        return /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-pass" }, wp.i18n.__("PASS", "timelygp-agent-friendly"));
      }
      if (status === "fail") {
        return /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-fail" }, wp.i18n.__("FAIL", "timelygp-agent-friendly"));
      }
      if (status === "not_measured") {
        return /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-warn" }, wp.i18n.__("NOT MEASURED", "timelygp-agent-friendly"));
      }
      return /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-neutral" }, wp.i18n.__("NOT APPLICABLE", "timelygp-agent-friendly"));
    };
    const filterLabel = (st) => {
      if (st === "all") {
        return wp.i18n.sprintf(
          /* translators: %d: total number of checks. */
          wp.i18n.__("All (%d)", "timelygp-agent-friendly"),
          checks.length
        );
      }
      if (st === "fail") {
        return wp.i18n.__("FAIL", "timelygp-agent-friendly");
      }
      if (st === "pass") {
        return wp.i18n.__("PASS", "timelygp-agent-friendly");
      }
      if (st === "not_measured") {
        return wp.i18n.__("NOT MEASURED", "timelygp-agent-friendly");
      }
      return wp.i18n.__("NOT APPLICABLE", "timelygp-agent-friendly");
    };
    return /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", flexWrap: "wrap", gap: "10px" } }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("h2", { className: "ag-card-title", style: { margin: 0 } }, wp.i18n.__("Local Tier-1 Audit Scanner (No Page Quotas)", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#64748b" } }, wp.i18n.sprintf(
      /* translators: %s: site home URL. */
      wp.i18n.__(
        "Select your homepage and any published pages, posts, or products on %s to scan deterministically.",
        "timelygp-agent-friendly"
      ),
      homeUrl
    ))), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", gap: "8px", flexWrap: "wrap" } }, /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        type: "button",
        className: "ag-btn ag-btn-primary",
        disabled: scanning || selectedUrls.length === 0,
        onClick: () => onRunUrls(selectedUrls)
      },
      scanning ? wp.i18n.__("Running Audit Loop\u2026", "timelygp-agent-friendly") : wp.i18n.sprintf(
        /* translators: %d: number of selected URLs. */
        wp.i18n.__("Scan Selected (%d)", "timelygp-agent-friendly"),
        selectedUrls.length
      )
    ), failedCount > 0 && /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn ag-btn-dark", onClick: () => onCopyPrompt() }, wp.i18n.sprintf(
      /* translators: %d: number of failed checks. */
      wp.i18n._n(
        "Copy Prompt for %d Failed Check",
        "Copy Prompt for All %d Failed Checks",
        failedCount,
        "timelygp-agent-friendly"
      ),
      failedCount
    )))), /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        className: "ag-url-picker",
        role: "group",
        "aria-label": wp.i18n.__("Selectable site URLs", "timelygp-agent-friendly")
      },
      selectableUrls.map((item) => /* @__PURE__ */ wp.element.createElement(
        "label",
        {
          key: item.url,
          style: {
            display: "flex",
            alignItems: "center",
            gap: "8px",
            padding: "4px 0",
            fontSize: "13px"
          }
        },
        /* @__PURE__ */ wp.element.createElement(
          "input",
          {
            type: "checkbox",
            checked: selectedUrls.includes(item.url),
            onChange: () => toggleUrl(item.url)
          }
        ),
        /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-neutral", style: { textTransform: "uppercase", fontSize: "10.5px" } }, item.type),
        /* @__PURE__ */ wp.element.createElement("strong", null, item.title),
        /* @__PURE__ */ wp.element.createElement("span", { style: { color: "#64748b", fontSize: "12px" } }, item.url)
      ))
    ), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", gap: "8px", alignItems: "center", flexWrap: "wrap" } }, /* @__PURE__ */ wp.element.createElement("label", { htmlFor: "ag-custom-url", className: "ag-label", style: { margin: 0 } }, wp.i18n.__("Add another same-host URL:", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement(
      "input",
      {
        id: "ag-custom-url",
        type: "url",
        className: "ag-input",
        style: { maxWidth: "420px" },
        placeholder: `${homeUrl}sample-page/`,
        value: customUrl,
        onChange: (e) => setCustomUrl(e.target.value)
      }
    ), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn", onClick: handleAddCustomUrl }, wp.i18n.__("Add URL", "timelygp-agent-friendly")))), snapshot ? /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        style: {
          display: "flex",
          justifyContent: "space-between",
          alignItems: "center",
          flexWrap: "wrap",
          gap: "10px",
          marginBottom: "14px"
        }
      },
      /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("h3", { className: "ag-card-title", style: { margin: 0 } }, wp.i18n.sprintf(
        /* translators: %s: audited target URL. */
        wp.i18n.__("Checklist Results for %s", "timelygp-agent-friendly"),
        snapshot.target_url
      )), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#64748b" } }, wp.i18n.sprintf(
        /* translators: 1: overall numeric score or dash, 2: basis label, 3: UTC timestamp. */
        wp.i18n.__("Score: %1$s \xB7 %2$s \xB7 Scanned %3$s UTC", "timelygp-agent-friendly"),
        snapshot.overall_score !== null ? String(snapshot.overall_score) : "\u2014",
        snapshot.score.basis_label,
        snapshot.created_at
      ))),
      /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", gap: "6px", flexWrap: "wrap" } }, ["all", "fail", "pass", "not_measured", "not_applicable"].map((st) => /* @__PURE__ */ wp.element.createElement(
        "button",
        {
          key: st,
          type: "button",
          className: `ag-btn ${statusFilter === st ? "ag-btn-primary" : ""}`,
          onClick: () => setStatusFilter(st)
        },
        filterLabel(st)
      )))
    ), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-check-list" }, filteredChecks.map((chk) => /* @__PURE__ */ wp.element.createElement(
      "div",
      {
        key: chk.id,
        className: `ag-check-card ${chk.status === "fail" ? "is-fail" : chk.status === "pass" ? "is-pass" : ""}`
      },
      /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: "10px", flexWrap: "wrap" } }, /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", alignItems: "center", gap: "7px", flexWrap: "wrap" } }, statusBadge(chk.status), /* @__PURE__ */ wp.element.createElement("code", { style: { fontWeight: 700 } }, chk.id), /* @__PURE__ */ wp.element.createElement("strong", null, chk.title), chk.is_p0_cap && /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-fail" }, wp.i18n.__("P0 Cap 59", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-neutral" }, wp.i18n.sprintf(
        /* translators: 1: pillar code, 2: weight points. */
        wp.i18n.__("%1$s \xB7 %2$d pts", "timelygp-agent-friendly"),
        chk.pillar.toUpperCase(),
        chk.weights[profile] ?? 0
      ))), chk.status === "fail" && /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", gap: "6px", flexWrap: "wrap" } }, chk.fix_action && /* @__PURE__ */ wp.element.createElement(
        "button",
        {
          type: "button",
          className: "ag-btn ag-btn-primary",
          disabled: applyingAction === chk.fix_action,
          onClick: () => onApplyFix(chk.fix_action)
        },
        applyingAction === chk.fix_action ? wp.i18n.__("Applying\u2026", "timelygp-agent-friendly") : chk.fix_action === "configure_robots" ? wp.i18n.__("Enable Open Bot Policy", "timelygp-agent-friendly") : chk.fix_action === "enable_llms" ? wp.i18n.__("Enable /llms.txt", "timelygp-agent-friendly") : wp.i18n.__("Create Draft Trust Pages", "timelygp-agent-friendly")
      ), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn ag-btn-dark", onClick: () => onCopyPrompt(chk.id) }, wp.i18n.__("Copy AI Fix Prompt", "timelygp-agent-friendly")))),
      /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "13.5px", color: "#334155", marginTop: "7px" } }, chk.summary),
      chk.evidence && /* @__PURE__ */ wp.element.createElement("pre", { className: "ag-code-pre", style: { fontSize: "11.5px", padding: "8px 11px" } }, chk.evidence),
      chk.status === "fail" && chk.fix_hint && /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#0f766e", marginTop: "7px", fontWeight: 500 } }, wp.i18n.sprintf(
        /* translators: %s: actionable remediation hint. */
        wp.i18n.__("How to fix: %s", "timelygp-agent-friendly"),
        chk.fix_hint
      ))
    ))), /* @__PURE__ */ wp.element.createElement("div", { style: { marginTop: "20px", borderTop: "1px solid #e2e8f0", paddingTop: "14px" } }, /* @__PURE__ */ wp.element.createElement("h4", { style: { margin: "0 0 8px", fontSize: "14px" } }, wp.i18n.__("Emerging Protocols (Informational \xB7 0 Score Points)", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-check-list" }, snapshot.score.emerging.map((em) => /* @__PURE__ */ wp.element.createElement("div", { key: em.id, className: "ag-check-card", style: { background: "#f8fafc" } }, /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", alignItems: "center", gap: "8px", flexWrap: "wrap" } }, /* @__PURE__ */ wp.element.createElement("span", { className: "ag-badge ag-badge-neutral" }, em.badge), /* @__PURE__ */ wp.element.createElement("strong", null, em.title)), /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "13px", color: "#475569", marginTop: "5px" } }, em.summary)))))) : /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement("p", { style: { margin: 0, fontSize: "14px", color: "#475569" } }, wp.i18n.__(
      "No audit snapshots recorded yet. Click Scan Selected above to run your first deterministic check.",
      "timelygp-agent-friendly"
    ))), history.length > 0 && /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, /* @__PURE__ */ wp.element.createElement("h3", { className: "ag-card-title" }, wp.i18n.__("Recent Audit Snapshots (Latest 20 Kept per URL)", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("table", { className: "ag-table" }, /* @__PURE__ */ wp.element.createElement("thead", null, /* @__PURE__ */ wp.element.createElement("tr", null, /* @__PURE__ */ wp.element.createElement("th", null, wp.i18n.__("Target URL", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("th", null, wp.i18n.__("Scope", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("th", null, wp.i18n.__("Checklist Score", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("th", null, wp.i18n.__("Timestamp (UTC)", "timelygp-agent-friendly")))), /* @__PURE__ */ wp.element.createElement("tbody", null, history.map((row) => /* @__PURE__ */ wp.element.createElement("tr", { key: row.id }, /* @__PURE__ */ wp.element.createElement("td", null, row.target_url), /* @__PURE__ */ wp.element.createElement("td", null, row.scope), /* @__PURE__ */ wp.element.createElement("td", null, /* @__PURE__ */ wp.element.createElement("strong", null, row.overall_score !== null ? row.overall_score : "\u2014")), /* @__PURE__ */ wp.element.createElement("td", null, row.created_at)))))));
  }

  // admin-ui/components/PreviewModal.tsx
  function PreviewModal({ title, subtitle, content, onClose }) {
    const [copied, setCopied] = wp.element.useState(false);
    const handleCopy = () => {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(content).then(() => {
          setCopied(true);
          window.setTimeout(() => setCopied(false), 2e3);
        });
      }
    };
    return /* @__PURE__ */ wp.element.createElement("div", { className: "ag-modal-backdrop", role: "dialog", "aria-modal": "true", "aria-label": title }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-modal" }, /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", gap: "12px" } }, /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("h3", { style: { margin: 0, fontSize: "16px" } }, title), subtitle && /* @__PURE__ */ wp.element.createElement("div", { style: { fontSize: "12.5px", color: "#64748b", marginTop: "2px" } }, subtitle)), /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        type: "button",
        className: "ag-btn",
        onClick: onClose,
        "aria-label": wp.i18n.__("Close modal", "timelygp-agent-friendly")
      },
      wp.i18n.__("Close", "timelygp-agent-friendly")
    )), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-modal-body" }, /* @__PURE__ */ wp.element.createElement("pre", { className: "ag-code-pre" }, content)), /* @__PURE__ */ wp.element.createElement("div", { style: { display: "flex", justifyContent: "flex-end", gap: "8px" } }, /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn ag-btn-primary", onClick: handleCopy }, copied ? wp.i18n.__("Copied to Clipboard", "timelygp-agent-friendly") : wp.i18n.__("Copy Text", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("button", { type: "button", className: "ag-btn", onClick: onClose }, wp.i18n.__("Done", "timelygp-agent-friendly")))));
  }

  // admin-ui/App.tsx
  var DEFAULT_SETTINGS = {
    site_profile: "auto",
    actionable_site_declared: false,
    robots_enabled: false,
    robots_mode: "suggest",
    bot_policy: "none",
    custom_blocked_bots: [],
    content_signal_enabled: false,
    llms_enabled: false,
    llms_post_types: ["page", "post"],
    llms_max_items: 50,
    link_headers_enabled: false,
    delete_data_on_uninstall: false
  };
  var DEFAULT_BOTS = {
    live_agents: ["ChatGPT-User", "Claude-User", "Perplexity-User", "MistralAI-User"],
    search_crawlers: ["OAI-SearchBot", "Claude-SearchBot", "PerplexityBot", "DuckAssistBot"],
    training_crawlers: ["GPTBot", "ClaudeBot", "Google-Extended", "Applebot-Extended", "CCBot", "Bytespider", "Meta-ExternalAgent"]
  };
  function App() {
    const boot = timelygpAgentFriendlyApi.config();
    const [view, setView] = wp.element.useState(boot.initialView);
    const [loading, setLoading] = wp.element.useState(true);
    const [scanning, setScanning] = wp.element.useState(false);
    const [saving, setSaving] = wp.element.useState(false);
    const [applyingAction, setApplyingAction] = wp.element.useState(null);
    const [snapshot, setSnapshot] = wp.element.useState(null);
    const [history, setHistory] = wp.element.useState([]);
    const [selectableUrls, setSelectableUrls] = wp.element.useState([]);
    const [settings, setSettings] = wp.element.useState(DEFAULT_SETTINGS);
    const [resolvedProfile, setResolvedProfile] = wp.element.useState("blog");
    const [knownBots, setKnownBots] = wp.element.useState(DEFAULT_BOTS);
    const [conflicts, setConflicts] = wp.element.useState(null);
    const [robotsVerify, setRobotsVerify] = wp.element.useState(null);
    const [notice, setNotice] = wp.element.useState(null);
    const [modal, setModal] = wp.element.useState(null);
    wp.element.useEffect(() => {
      Promise.all([
        timelygpAgentFriendlyApi.fetchLatestAudit(),
        timelygpAgentFriendlyApi.fetchSettings(),
        timelygpAgentFriendlyApi.fetchConflicts()
      ]).then(([auditRes, settingsRes, conflictRes]) => {
        setSnapshot(auditRes.latest);
        setHistory(auditRes.history);
        setSelectableUrls(
          auditRes.selectable_urls.length > 0 ? auditRes.selectable_urls : [{ title: wp.i18n.__("Homepage", "timelygp-agent-friendly"), url: boot.homeUrl, type: "home" }]
        );
        setSettings(settingsRes.settings);
        setResolvedProfile(settingsRes.resolved_profile);
        setKnownBots(settingsRes.known_bots);
        setConflicts(conflictRes);
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Failed to load TimelyGP Agent Friendly state.", "timelygp-agent-friendly")
        });
      }).finally(() => setLoading(false));
    }, []);
    const handleRunScan = (urls) => {
      setScanning(true);
      setNotice(null);
      timelygpAgentFriendlyApi.runAudit(urls).then((res) => {
        setSnapshot(res.latest);
        setHistory(res.history);
        const msg = res.rejected_urls.length > 0 ? wp.i18n.sprintf(
          /* translators: 1: scanned URL count, 2: rejected off-host URL count. */
          wp.i18n.__("Scanned %1$d URL(s). Ignored %2$d off-host URL(s).", "timelygp-agent-friendly"),
          res.snapshots.length,
          res.rejected_urls.length
        ) : wp.i18n.sprintf(
          /* translators: %d: scanned URL count. */
          wp.i18n._n(
            "Completed deterministic audit across %d URL.",
            "Completed deterministic audit across %d URLs.",
            res.snapshots.length,
            "timelygp-agent-friendly"
          ),
          res.snapshots.length
        );
        setNotice({ type: "ok", text: msg });
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Audit scan failed.", "timelygp-agent-friendly")
        });
      }).finally(() => setScanning(false));
    };
    const handleSaveSettings = () => {
      setSaving(true);
      setNotice(null);
      timelygpAgentFriendlyApi.saveSettings(settings).then((res) => {
        setSettings(res.settings);
        setResolvedProfile(res.resolved_profile);
        setRobotsVerify(res.robots_verification);
        setNotice({ type: "ok", text: wp.i18n.__("Settings saved.", "timelygp-agent-friendly") });
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Could not save settings.", "timelygp-agent-friendly")
        });
      }).finally(() => setSaving(false));
    };
    const handlePreview = (type) => {
      timelygpAgentFriendlyApi.previewFix(type, settings).then((res) => {
        setModal({
          title: type === "robots" ? wp.i18n.__("Preview: robots.txt Output (RFC 9309)", "timelygp-agent-friendly") : wp.i18n.__("Preview: /llms.txt Output", "timelygp-agent-friendly"),
          subtitle: res.live_status?.message,
          content: res.preview || wp.i18n.__("(Empty output \u2014 select a policy or ensure public posts exist.)", "timelygp-agent-friendly")
        });
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Preview request failed.", "timelygp-agent-friendly")
        });
      });
    };
    const handleApplyFix = (action) => {
      setApplyingAction(action);
      setNotice(null);
      timelygpAgentFriendlyApi.applyFix({ action }).then((res) => {
        if (res.settings) {
          setSettings(res.settings);
        }
        if (res.robots_verification !== void 0) {
          setRobotsVerify(res.robots_verification ?? null);
        }
        setNotice({ type: "ok", text: res.message });
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Fix action failed.", "timelygp-agent-friendly")
        });
      }).finally(() => setApplyingAction(null));
    };
    const handlePromptModal = (checkId) => {
      timelygpAgentFriendlyApi.generatePrompt(checkId, snapshot?.target_url).then((res) => {
        setModal({
          title: checkId ? wp.i18n.sprintf(
            /* translators: %s: audit check identifier such as AG-FIND-01. */
            wp.i18n.__("AI Fix Prompt (%s)", "timelygp-agent-friendly"),
            checkId
          ) : wp.i18n.__("AI Fix Prompt (All Failed Checks)", "timelygp-agent-friendly"),
          subtitle: wp.i18n.__(
            "Site evidence is enclosed in UNTRUSTED SITE EVIDENCE blocks (<=300 chars). Safe to paste into Claude Code or Cursor.",
            "timelygp-agent-friendly"
          ),
          content: res.prompt
        });
      }).catch((err) => {
        setNotice({
          type: "err",
          text: err instanceof Error ? err.message : wp.i18n.__("Could not generate AI fix prompt.", "timelygp-agent-friendly")
        });
      });
    };
    return /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("header", { className: "ag-topbar" }, /* @__PURE__ */ wp.element.createElement("div", { className: "ag-brand" }, /* @__PURE__ */ wp.element.createElement("span", { className: "ag-brand-mark", "aria-hidden": "true", style: { fontSize: "13px", width: "40px" } }, "TG"), /* @__PURE__ */ wp.element.createElement("div", null, /* @__PURE__ */ wp.element.createElement("h1", { className: "ag-brand-title" }, wp.i18n.__("TimelyGP Agent Friendly", "timelygp-agent-friendly")), /* @__PURE__ */ wp.element.createElement("div", { className: "ag-brand-sub" }, wp.i18n.sprintf(
      /* translators: %s: plugin version string. */
      wp.i18n.__("AI Crawl, Schema & llms.txt Audit \xB7 by Timely Growth Partner \xB7 v%s", "timelygp-agent-friendly"),
      boot.version
    )))), /* @__PURE__ */ wp.element.createElement("nav", { className: "ag-nav", "aria-label": wp.i18n.__("TimelyGP Agent Friendly Sections", "timelygp-agent-friendly") }, /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        type: "button",
        className: `ag-tab ${view === "dashboard" ? "is-active" : ""}`,
        onClick: () => setView("dashboard")
      },
      wp.i18n.__("Dashboard & Quick Fixes", "timelygp-agent-friendly")
    ), /* @__PURE__ */ wp.element.createElement(
      "button",
      {
        type: "button",
        className: `ag-tab ${view === "audit" ? "is-active" : ""}`,
        onClick: () => setView("audit")
      },
      wp.i18n.__("Audit & Page Scanner", "timelygp-agent-friendly")
    ))), notice && /* @__PURE__ */ wp.element.createElement("div", { className: `ag-alert ${notice.type === "err" ? "ag-alert-danger" : ""}`, role: "status" }, notice.text), loading ? /* @__PURE__ */ wp.element.createElement("div", { className: "ag-card" }, wp.i18n.__("Loading TimelyGP Agent Friendly configuration\u2026", "timelygp-agent-friendly")) : view === "dashboard" ? /* @__PURE__ */ wp.element.createElement(
      DashboardPage,
      {
        snapshot,
        settings,
        resolvedProfile,
        knownBots,
        conflicts,
        robotsVerify,
        defaultDisclaimer: boot.disclaimer,
        scanning,
        saving,
        onRunHomepageScan: () => handleRunScan([boot.homeUrl]),
        onChangeSettings: (patch) => setSettings((prev) => ({ ...prev, ...patch })),
        onSaveSettings: handleSaveSettings,
        onPreview: handlePreview,
        onCopyAllPrompts: () => handlePromptModal()
      }
    ) : /* @__PURE__ */ wp.element.createElement(
      AuditPage,
      {
        snapshot,
        history,
        selectableUrls,
        homeUrl: boot.homeUrl,
        scanning,
        applyingAction,
        onRunUrls: handleRunScan,
        onApplyFix: handleApplyFix,
        onCopyPrompt: handlePromptModal
      }
    ), modal && /* @__PURE__ */ wp.element.createElement(
      PreviewModal,
      {
        title: modal.title,
        subtitle: modal.subtitle,
        content: modal.content,
        onClose: () => setModal(null)
      }
    ));
  }

  // admin-ui/index.tsx
  function mountTimelygpAgentFriendlyAdmin() {
    const rootEl = document.getElementById("timelygp-agent-friendly-admin-root");
    if (!rootEl || !window.wp || !window.wp.element) {
      return;
    }
    const el = window.wp.element.createElement(App, null);
    if (typeof window.wp.element.createRoot === "function") {
      window.wp.element.createRoot(rootEl).render(el);
    } else if (typeof window.wp.element.render === "function") {
      window.wp.element.render(el, rootEl);
    }
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mountTimelygpAgentFriendlyAdmin);
  } else {
    mountTimelygpAgentFriendlyAdmin();
  }
})();
