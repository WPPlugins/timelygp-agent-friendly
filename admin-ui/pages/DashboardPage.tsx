import type {
  TimelygpAgentFriendlySettings,
  AuditSnapshot,
  BotPolicy,
  ConflictReport,
  EffectiveProfile,
  KnownBots,
  RobotsMode,
  RobotsVerification,
  SiteProfile,
} from '../types';
import { ScoreCard } from '../components/ScoreCard';

interface DashboardPageProps {
  snapshot: AuditSnapshot | null;
  settings: TimelygpAgentFriendlySettings;
  resolvedProfile: EffectiveProfile;
  knownBots: KnownBots;
  conflicts: ConflictReport | null;
  robotsVerify: RobotsVerification | null;
  defaultDisclaimer: string;
  scanning: boolean;
  saving: boolean;
  onRunHomepageScan: () => void;
  onChangeSettings: (patch: Partial<TimelygpAgentFriendlySettings>) => void;
  onSaveSettings: () => void;
  onPreview: (type: 'robots' | 'llms') => void;
  onCopyAllPrompts: () => void;
}

export function DashboardPage({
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
  onCopyAllPrompts,
}: DashboardPageProps): JSX.Element {
  const allBots = [
    ...knownBots.live_agents,
    ...knownBots.search_crawlers,
    ...knownBots.training_crawlers,
  ];

  const failedCount = snapshot?.score.failed_checks ?? 0;

  const toggleCustomBot = (bot: string): void => {
    const exists = settings.custom_blocked_bots.includes(bot);
    const next = exists
      ? settings.custom_blocked_bots.filter((b) => b !== bot)
      : [...settings.custom_blocked_bots, bot];
    onChangeSettings({ custom_blocked_bots: next });
  };

  return (
    <div className="ag-layout-2col">
      <div>
        <ScoreCard
          snapshot={snapshot}
          defaultDisclaimer={defaultDisclaimer}
          scanning={scanning}
          onRunQuickScan={onRunHomepageScan}
        />

        {conflicts && (
          <div className="ag-card">
            <h3 className="ag-card-title">{wp.i18n.__('Conflict Guard (Read-Only)', 'timelygp-agent-friendly')}</h3>
            <div style={{ fontSize: '12.5px', color: '#475569', marginBottom: '8px' }}>
              {wp.i18n.__(
                'TimelyGP Agent Friendly never disables or edits other plugins. Detected environment:',
                'timelygp-agent-friendly'
              )}
            </div>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '6px', marginBottom: '8px' }}>
              <span className={`ag-badge ${conflicts.coexistence_ok ? 'ag-badge-pass' : 'ag-badge-warn'}`}>
                {conflicts.coexistence_ok
                  ? wp.i18n.__('Co-existence OK', 'timelygp-agent-friendly')
                  : wp.i18n.__('Manual Check Needed', 'timelygp-agent-friendly')}
              </span>
              {conflicts.woocommerce_active && <span className="ag-badge ag-badge-teal">WooCommerce</span>}
              {conflicts.cloudflare_detected && <span className="ag-badge ag-badge-teal">Cloudflare</span>}
              {conflicts.seo_plugins.map((p) => (
                <span key={p} className="ag-badge ag-badge-neutral">
                  {p}
                </span>
              ))}
              {conflicts.cache_layers.map((c) => (
                <span key={c} className="ag-badge ag-badge-neutral">
                  {c}
                </span>
              ))}
              {conflicts.page_builders.map((b) => (
                <span key={b} className="ag-badge ag-badge-neutral">
                  {b}
                </span>
              ))}
            </div>
            {conflicts.notices.map((n) => (
              <div
                key={n.code}
                className={`ag-alert ${n.level === 'warning' ? 'ag-alert-warn' : ''}`}
                style={{ fontSize: '12.5px', padding: '9px 12px', marginBottom: '8px' }}
              >
                {n.message}
              </div>
            ))}
          </div>
        )}
      </div>

      <div>
        <div className="ag-card">
          <div
            style={{
              display: 'flex',
              justifyContent: 'space-between',
              alignItems: 'center',
              flexWrap: 'wrap',
              gap: '10px',
              marginBottom: '14px',
            }}
          >
            <div>
              <h2 className="ag-card-title" style={{ margin: 0 }}>
                {wp.i18n.__('Safe Opt-In Controls & Quick Fixes', 'timelygp-agent-friendly')}
              </h2>
              <div style={{ fontSize: '12.5px', color: '#64748b' }}>
                {wp.i18n.__(
                  'All public outputs start turned OFF on fresh install until you explicitly enable and save them.',
                  'timelygp-agent-friendly'
                )}
              </div>
            </div>
            {failedCount > 0 && (
              <button type="button" className="ag-btn ag-btn-dark" onClick={onCopyAllPrompts}>
                {wp.i18n.sprintf(
                  /* translators: %d: number of failed checks. */
                  wp.i18n._n(
                    'Copy AI Fix Prompt (%d failed check)',
                    'Copy AI Fix Prompt (%d failed checks)',
                    failedCount,
                    'timelygp-agent-friendly'
                  ),
                  failedCount
                )}
              </button>
            )}
          </div>

          {/* 1. Site Profile */}
          <div className="ag-control-row">
            <div className="ag-control-head">
              <div>
                <strong>{wp.i18n.__('1. Site Scoring Profile', 'timelygp-agent-friendly')}</strong>{' '}
                <span className="ag-badge ag-badge-teal">
                  {wp.i18n.sprintf(
                    /* translators: %s: active site profile code. */
                    wp.i18n.__('Active: %s', 'timelygp-agent-friendly'),
                    resolvedProfile.toUpperCase()
                  )}
                </span>
                <div style={{ fontSize: '12.5px', color: '#475569', marginTop: '3px' }}>
                  {wp.i18n.__(
                    'Adjusts checklist weights for Blog/Publisher, SaaS/Service, or WooCommerce stores.',
                    'timelygp-agent-friendly'
                  )}
                </div>
              </div>
            </div>
            <div className="ag-field-grid">
              <div>
                <label className="ag-label" htmlFor="ag-site-profile">
                  {wp.i18n.__('Site Type', 'timelygp-agent-friendly')}
                </label>
                <select
                  id="ag-site-profile"
                  className="ag-select"
                  value={settings.site_profile}
                  onChange={(e) => onChangeSettings({ site_profile: (e.target as HTMLSelectElement).value as SiteProfile })}
                >
                  <option value="auto">
                    {wp.i18n.sprintf(
                      /* translators: %s: auto-detected site profile name. */
                      wp.i18n.__('Auto-detect (%s)', 'timelygp-agent-friendly'),
                      resolvedProfile
                    )}
                  </option>
                  <option value="blog">{wp.i18n.__('Blog / Publisher / Content', 'timelygp-agent-friendly')}</option>
                  <option value="saas">{wp.i18n.__('SaaS / Agency / Service Business', 'timelygp-agent-friendly')}</option>
                  <option value="woocommerce">{wp.i18n.__('WooCommerce Store', 'timelygp-agent-friendly')}</option>
                </select>
              </div>
              {resolvedProfile === 'saas' && (
                <div style={{ display: 'flex', alignItems: 'center', paddingTop: '18px' }}>
                  <label style={{ fontSize: '12.5px', display: 'flex', alignItems: 'center', gap: '7px' }}>
                    <input
                      type="checkbox"
                      checked={settings.actionable_site_declared}
                      onChange={(e) =>
                        onChangeSettings({ actionable_site_declared: (e.target as HTMLInputElement).checked })
                      }
                    />
                    {wp.i18n.__(
                      'Agents are expected to execute programmatic actions (enables MCP/CLI check AG-ACT-05)',
                      'timelygp-agent-friendly'
                    )}
                  </label>
                </div>
              )}
            </div>
          </div>

          {/* 2. robots.txt Bot Policy */}
          <div className="ag-control-row">
            <div className="ag-control-head">
              <div>
                <strong>{wp.i18n.__('2. AI Bot Access Policy (robots.txt)', 'timelygp-agent-friendly')}</strong>{' '}
                <span className="ag-badge ag-badge-teal">{wp.i18n.__('Stable · Free', 'timelygp-agent-friendly')}</span>
                <div style={{ fontSize: '12.5px', color: '#475569', marginTop: '3px' }}>
                  {wp.i18n.__(
                    'Copies your site existing User-agent: * Allow/Disallow rules into every named bot group (RFC 9309 safe). Emits nothing if WordPress indexing is discouraged.',
                    'timelygp-agent-friendly'
                  )}
                </div>
              </div>
              <label style={{ display: 'flex', alignItems: 'center', gap: '6px', fontWeight: 600, fontSize: '13px' }}>
                <input
                  type="checkbox"
                  checked={settings.robots_enabled}
                  onChange={(e) => onChangeSettings({ robots_enabled: (e.target as HTMLInputElement).checked })}
                />
                {wp.i18n.__('Enable', 'timelygp-agent-friendly')}
              </label>
            </div>

            <div className="ag-field-grid">
              <div>
                <label className="ag-label" htmlFor="ag-bot-policy">
                  {wp.i18n.__('Bot Policy Choice', 'timelygp-agent-friendly')}
                </label>
                <select
                  id="ag-bot-policy"
                  className="ag-select"
                  value={settings.bot_policy}
                  onChange={(e) => onChangeSettings({ bot_policy: (e.target as HTMLSelectElement).value as BotPolicy })}
                >
                  <option value="none">{wp.i18n.__('Select a policy…', 'timelygp-agent-friendly')}</option>
                  <option value="open">
                    {wp.i18n.__('Open for AI (Allow live, search & training)', 'timelygp-agent-friendly')}
                  </option>
                  <option value="balanced_commerce">
                    {wp.i18n.__(
                      'Balanced Commerce (Allow live & search; block training — business choice)',
                      'timelygp-agent-friendly'
                    )}
                  </option>
                  <option value="strict_custom">
                    {wp.i18n.__('Strict / Custom Bot Selection', 'timelygp-agent-friendly')}
                  </option>
                </select>
              </div>

              <div>
                <label className="ag-label" htmlFor="ag-robots-mode">
                  {wp.i18n.__('Delivery Mode', 'timelygp-agent-friendly')}
                </label>
                <select
                  id="ag-robots-mode"
                  className="ag-select"
                  value={settings.robots_mode}
                  onChange={(e) => onChangeSettings({ robots_mode: (e.target as HTMLSelectElement).value as RobotsMode })}
                >
                  <option value="suggest">
                    {wp.i18n.__('Suggest / Copy Only (Does not alter live robots.txt)', 'timelygp-agent-friendly')}
                  </option>
                  <option value="active">
                    {wp.i18n.__('Active Filter (Append via WordPress robots_txt hook)', 'timelygp-agent-friendly')}
                  </option>
                </select>
              </div>
            </div>

            {settings.bot_policy === 'strict_custom' && (
              <div style={{ marginTop: '12px' }}>
                <div className="ag-label">
                  {wp.i18n.__(
                    'Select Bots to Disallow (Unchecked bots inherit User-agent: * rules):',
                    'timelygp-agent-friendly'
                  )}
                </div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: '10px', marginTop: '6px' }}>
                  {allBots.map((bot) => (
                    <label key={bot} style={{ fontSize: '12.5px', display: 'inline-flex', alignItems: 'center', gap: '5px' }}>
                      <input
                        type="checkbox"
                        checked={settings.custom_blocked_bots.includes(bot)}
                        onChange={() => toggleCustomBot(bot)}
                      />
                      {bot}
                    </label>
                  ))}
                </div>
              </div>
            )}

            <div style={{ marginTop: '10px', display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px' }}>
              <label style={{ fontSize: '12.5px', display: 'inline-flex', alignItems: 'center', gap: '6px' }}>
                <input
                  type="checkbox"
                  checked={settings.content_signal_enabled}
                  onChange={(e) =>
                    onChangeSettings({ content_signal_enabled: (e.target as HTMLInputElement).checked })
                  }
                />
                {wp.i18n.__('Include aligned Content-Signal header/comment', 'timelygp-agent-friendly')}
              </label>
              <button type="button" className="ag-btn" onClick={() => onPreview('robots')}>
                {wp.i18n.__('Preview robots.txt Output', 'timelygp-agent-friendly')}
              </button>
            </div>

            {robotsVerify && (
              <div
                className={`ag-alert ${robotsVerify.marker_found ? '' : 'ag-alert-warn'}`}
                style={{ marginTop: '10px', marginBottom: 0, fontSize: '12.5px', padding: '8px 12px' }}
              >
                {robotsVerify.message}
              </div>
            )}
          </div>

          {/* 3. /llms.txt Generator */}
          <div className="ag-control-row">
            <div className="ag-control-head">
              <div>
                <strong>{wp.i18n.__('3. /llms.txt Site Summary Index', 'timelygp-agent-friendly')}</strong>{' '}
                <span className="ag-badge ag-badge-teal">{wp.i18n.__('Stable · Free', 'timelygp-agent-friendly')}</span>
                <div style={{ fontSize: '12.5px', color: '#475569', marginTop: '3px' }}>
                  {wp.i18n.__(
                    'Serves /llms.txt using a database-stored background cache (auto-purged on privacy, SEO noindex, or membership changes) only if another plugin or physical file does not already provide one. Filtered through PublicGate (logged-out user 0, fail-closed on supported membership/LMS plugins).',
                    'timelygp-agent-friendly'
                  )}
                </div>
              </div>
              <label style={{ display: 'flex', alignItems: 'center', gap: '6px', fontWeight: 600, fontSize: '13px' }}>
                <input
                  type="checkbox"
                  checked={settings.llms_enabled}
                  onChange={(e) => onChangeSettings({ llms_enabled: (e.target as HTMLInputElement).checked })}
                />
                {wp.i18n.__('Enable', 'timelygp-agent-friendly')}
              </label>
            </div>

            <div style={{ marginTop: '10px', display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '8px' }}>
              <label style={{ fontSize: '12.5px', display: 'inline-flex', alignItems: 'center', gap: '6px' }}>
                <input
                  type="checkbox"
                  checked={settings.link_headers_enabled}
                  onChange={(e) =>
                    onChangeSettings({ link_headers_enabled: (e.target as HTMLInputElement).checked })
                  }
                />
                {wp.i18n.__('Output <link rel="llms-txt"> discovery tag in HTML <head>', 'timelygp-agent-friendly')}
              </label>
              <button type="button" className="ag-btn" onClick={() => onPreview('llms')}>
                {wp.i18n.__('Preview /llms.txt Output', 'timelygp-agent-friendly')}
              </button>
            </div>
          </div>

          {/* 4. Permanent Safety Guardrail Notice */}
          <div className="ag-control-row" style={{ background: '#f8fafc' }}>
            <div className="ag-control-head">
              <div>
                <strong>
                  {wp.i18n.__('4. Same-URL Accept: text/markdown Negotiation', 'timelygp-agent-friendly')}
                </strong>{' '}
                <span className="ag-badge ag-badge-fail">
                  {wp.i18n.__('Permanently Disabled', 'timelygp-agent-friendly')}
                </span>
                <div style={{ fontSize: '12.5px', color: '#475569', marginTop: '3px' }}>
                  {wp.i18n.__(
                    'Serving Markdown on canonical HTML URLs risks poisoning page/CDN caches and showing raw Markdown to human visitors. On Cloudflare sites, use Cloudflare edge Markdown for Agents instead.',
                    'timelygp-agent-friendly'
                  )}
                </div>
              </div>
            </div>
          </div>

          {/* 5. Uninstall Cleanup */}
          <div className="ag-control-row" style={{ marginBottom: '16px' }}>
            <label style={{ fontSize: '13px', display: 'flex', alignItems: 'center', gap: '8px' }}>
              <input
                type="checkbox"
                checked={settings.delete_data_on_uninstall}
                onChange={(e) =>
                  onChangeSettings({ delete_data_on_uninstall: (e.target as HTMLInputElement).checked })
                }
              />
              <span>
                <strong>{wp.i18n.__('Clean Uninstall:', 'timelygp-agent-friendly')}</strong>{' '}
                {wp.i18n.__(
                  'Remove TimelyGP Agent Friendly audit history table and database options if the plugin is uninstalled (otherwise data is kept by default).',
                  'timelygp-agent-friendly'
                )}
              </span>
            </label>
          </div>

          <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
            <button type="button" className="ag-btn ag-btn-primary" disabled={saving} onClick={onSaveSettings}>
              {saving
                ? wp.i18n.__('Saving & Verifying…', 'timelygp-agent-friendly')
                : wp.i18n.__('Save Settings', 'timelygp-agent-friendly')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
