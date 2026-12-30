import { timelygpAgentFriendlyApi } from './api';
import type {
  TimelygpAgentFriendlySettings,
  AuditHistoryRow,
  AuditSnapshot,
  ConflictReport,
  EffectiveProfile,
  KnownBots,
  RobotsVerification,
  SelectableUrl,
} from './types';
import { DashboardPage } from './pages/DashboardPage';
import { AuditPage } from './pages/AuditPage';
import { PreviewModal } from './components/PreviewModal';

const DEFAULT_SETTINGS: TimelygpAgentFriendlySettings = {
  site_profile: 'auto',
  actionable_site_declared: false,
  robots_enabled: false,
  robots_mode: 'suggest',
  bot_policy: 'none',
  custom_blocked_bots: [],
  content_signal_enabled: false,
  llms_enabled: false,
  llms_post_types: ['page', 'post'],
  llms_max_items: 50,
  link_headers_enabled: false,
  delete_data_on_uninstall: false,
};

const DEFAULT_BOTS: KnownBots = {
  live_agents: ['ChatGPT-User', 'Claude-User', 'Perplexity-User', 'MistralAI-User'],
  search_crawlers: ['OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot', 'DuckAssistBot'],
  training_crawlers: ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider', 'Meta-ExternalAgent'],
};

export function App(): JSX.Element {
  const boot = timelygpAgentFriendlyApi.config();
  const [view, setView] = wp.element.useState<'dashboard' | 'audit'>(boot.initialView);
  const [loading, setLoading] = wp.element.useState(true);
  const [scanning, setScanning] = wp.element.useState(false);
  const [saving, setSaving] = wp.element.useState(false);
  const [applyingAction, setApplyingAction] = wp.element.useState<string | null>(null);

  const [snapshot, setSnapshot] = wp.element.useState<AuditSnapshot | null>(null);
  const [history, setHistory] = wp.element.useState<AuditHistoryRow[]>([]);
  const [selectableUrls, setSelectableUrls] = wp.element.useState<SelectableUrl[]>([]);
  const [settings, setSettings] = wp.element.useState<TimelygpAgentFriendlySettings>(DEFAULT_SETTINGS);
  const [resolvedProfile, setResolvedProfile] = wp.element.useState<EffectiveProfile>('blog');
  const [knownBots, setKnownBots] = wp.element.useState<KnownBots>(DEFAULT_BOTS);
  const [conflicts, setConflicts] = wp.element.useState<ConflictReport | null>(null);
  const [robotsVerify, setRobotsVerify] = wp.element.useState<RobotsVerification | null>(null);

  const [notice, setNotice] = wp.element.useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const [modal, setModal] = wp.element.useState<{ title: string; subtitle?: string; content: string } | null>(null);

  wp.element.useEffect(() => {
    Promise.all([
      timelygpAgentFriendlyApi.fetchLatestAudit(),
      timelygpAgentFriendlyApi.fetchSettings(),
      timelygpAgentFriendlyApi.fetchConflicts(),
    ])
      .then(([auditRes, settingsRes, conflictRes]) => {
        setSnapshot(auditRes.latest);
        setHistory(auditRes.history);
        setSelectableUrls(
          auditRes.selectable_urls.length > 0
            ? auditRes.selectable_urls
            : [{ title: wp.i18n.__('Homepage', 'timelygp-agent-friendly'), url: boot.homeUrl, type: 'home' }]
        );
        setSettings(settingsRes.settings);
        setResolvedProfile(settingsRes.resolved_profile);
        setKnownBots(settingsRes.known_bots);
        setConflicts(conflictRes);
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text:
            err instanceof Error
              ? err.message
              : wp.i18n.__('Failed to load TimelyGP Agent Friendly state.', 'timelygp-agent-friendly'),
        });
      })
      .finally(() => setLoading(false));
  }, []);

  const handleRunScan = (urls: string[]): void => {
    setScanning(true);
    setNotice(null);
    timelygpAgentFriendlyApi
      .runAudit(urls)
      .then((res) => {
        setSnapshot(res.latest);
        setHistory(res.history);
        const msg =
          res.rejected_urls.length > 0
            ? wp.i18n.sprintf(
                /* translators: 1: scanned URL count, 2: rejected off-host URL count. */
                wp.i18n.__('Scanned %1$d URL(s). Ignored %2$d off-host URL(s).', 'timelygp-agent-friendly'),
                res.snapshots.length,
                res.rejected_urls.length
              )
            : wp.i18n.sprintf(
                /* translators: %d: scanned URL count. */
                wp.i18n._n(
                  'Completed deterministic audit across %d URL.',
                  'Completed deterministic audit across %d URLs.',
                  res.snapshots.length,
                  'timelygp-agent-friendly'
                ),
                res.snapshots.length
              );
        setNotice({ type: 'ok', text: msg });
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text: err instanceof Error ? err.message : wp.i18n.__('Audit scan failed.', 'timelygp-agent-friendly'),
        });
      })
      .finally(() => setScanning(false));
  };

  const handleSaveSettings = (): void => {
    setSaving(true);
    setNotice(null);
    timelygpAgentFriendlyApi
      .saveSettings(settings)
      .then((res) => {
        setSettings(res.settings);
        setResolvedProfile(res.resolved_profile);
        setRobotsVerify(res.robots_verification);
        setNotice({ type: 'ok', text: wp.i18n.__('Settings saved.', 'timelygp-agent-friendly') });
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text: err instanceof Error ? err.message : wp.i18n.__('Could not save settings.', 'timelygp-agent-friendly'),
        });
      })
      .finally(() => setSaving(false));
  };

  const handlePreview = (type: 'robots' | 'llms'): void => {
    timelygpAgentFriendlyApi
      .previewFix(type, settings)
      .then((res) => {
        setModal({
          title:
            type === 'robots'
              ? wp.i18n.__('Preview: robots.txt Output (RFC 9309)', 'timelygp-agent-friendly')
              : wp.i18n.__('Preview: /llms.txt Output', 'timelygp-agent-friendly'),
          subtitle: res.live_status?.message,
          content:
            res.preview ||
            wp.i18n.__('(Empty output — select a policy or ensure public posts exist.)', 'timelygp-agent-friendly'),
        });
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text: err instanceof Error ? err.message : wp.i18n.__('Preview request failed.', 'timelygp-agent-friendly'),
        });
      });
  };

  const handleApplyFix = (action: string): void => {
    setApplyingAction(action);
    setNotice(null);
    timelygpAgentFriendlyApi
      .applyFix({ action })
      .then((res) => {
        if (res.settings) {
          setSettings(res.settings);
        }
        if (res.robots_verification !== undefined) {
          setRobotsVerify(res.robots_verification ?? null);
        }
        setNotice({ type: 'ok', text: res.message });
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text: err instanceof Error ? err.message : wp.i18n.__('Fix action failed.', 'timelygp-agent-friendly'),
        });
      })
      .finally(() => setApplyingAction(null));
  };

  const handlePromptModal = (checkId?: string): void => {
    timelygpAgentFriendlyApi
      .generatePrompt(checkId, snapshot?.target_url)
      .then((res) => {
        setModal({
          title: checkId
            ? wp.i18n.sprintf(
                /* translators: %s: audit check identifier such as AG-FIND-01. */
                wp.i18n.__('AI Fix Prompt (%s)', 'timelygp-agent-friendly'),
                checkId
              )
            : wp.i18n.__('AI Fix Prompt (All Failed Checks)', 'timelygp-agent-friendly'),
          subtitle: wp.i18n.__(
            'Site evidence is enclosed in UNTRUSTED SITE EVIDENCE blocks (<=300 chars). Safe to paste into Claude Code or Cursor.',
            'timelygp-agent-friendly'
          ),
          content: res.prompt,
        });
      })
      .catch((err: unknown) => {
        setNotice({
          type: 'err',
          text:
            err instanceof Error
              ? err.message
              : wp.i18n.__('Could not generate AI fix prompt.', 'timelygp-agent-friendly'),
        });
      });
  };

  return (
    <div>
      <header className="ag-topbar">
        <div className="ag-brand">
          <span className="ag-brand-mark" aria-hidden="true" style={{ fontSize: '13px', width: '40px' }}>
            TG
          </span>
          <div>
            <h1 className="ag-brand-title">{wp.i18n.__('TimelyGP Agent Friendly', 'timelygp-agent-friendly')}</h1>
            <div className="ag-brand-sub">
              {wp.i18n.sprintf(
                /* translators: %s: plugin version string. */
                wp.i18n.__('AI Crawl, Schema & llms.txt Audit · by Timely Growth Partner · v%s', 'timelygp-agent-friendly'),
                boot.version
              )}
            </div>
          </div>
        </div>

        <nav className="ag-nav" aria-label={wp.i18n.__('TimelyGP Agent Friendly Sections', 'timelygp-agent-friendly')}>
          <button
            type="button"
            className={`ag-tab ${view === 'dashboard' ? 'is-active' : ''}`}
            onClick={() => setView('dashboard')}
          >
            {wp.i18n.__('Dashboard & Quick Fixes', 'timelygp-agent-friendly')}
          </button>
          <button
            type="button"
            className={`ag-tab ${view === 'audit' ? 'is-active' : ''}`}
            onClick={() => setView('audit')}
          >
            {wp.i18n.__('Audit & Page Scanner', 'timelygp-agent-friendly')}
          </button>
        </nav>
      </header>

      {notice && (
        <div className={`ag-alert ${notice.type === 'err' ? 'ag-alert-danger' : ''}`} role="status">
          {notice.text}
        </div>
      )}

      {loading ? (
        <div className="ag-card">
          {wp.i18n.__('Loading TimelyGP Agent Friendly configuration…', 'timelygp-agent-friendly')}
        </div>
      ) : view === 'dashboard' ? (
        <DashboardPage
          snapshot={snapshot}
          settings={settings}
          resolvedProfile={resolvedProfile}
          knownBots={knownBots}
          conflicts={conflicts}
          robotsVerify={robotsVerify}
          defaultDisclaimer={boot.disclaimer}
          scanning={scanning}
          saving={saving}
          onRunHomepageScan={() => handleRunScan([boot.homeUrl])}
          onChangeSettings={(patch) => setSettings((prev) => ({ ...prev, ...patch }))}
          onSaveSettings={handleSaveSettings}
          onPreview={handlePreview}
          onCopyAllPrompts={() => handlePromptModal()}
        />
      ) : (
        <AuditPage
          snapshot={snapshot}
          history={history}
          selectableUrls={selectableUrls}
          homeUrl={boot.homeUrl}
          scanning={scanning}
          applyingAction={applyingAction}
          onRunUrls={handleRunScan}
          onApplyFix={handleApplyFix}
          onCopyPrompt={handlePromptModal}
        />
      )}

      {modal && (
        <PreviewModal
          title={modal.title}
          subtitle={modal.subtitle}
          content={modal.content}
          onClose={() => setModal(null)}
        />
      )}
    </div>
  );
}
