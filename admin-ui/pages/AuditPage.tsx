import type { AuditCheckItem, AuditHistoryRow, AuditSnapshot, CheckStatus, SelectableUrl } from '../types';

interface AuditPageProps {
  snapshot: AuditSnapshot | null;
  history: AuditHistoryRow[];
  selectableUrls: SelectableUrl[];
  homeUrl: string;
  scanning: boolean;
  applyingAction: string | null;
  onRunUrls: (urls: string[]) => void;
  onApplyFix: (action: string) => void;
  onCopyPrompt: (checkId?: string) => void;
}

export function AuditPage({
  snapshot,
  history,
  selectableUrls,
  homeUrl,
  scanning,
  applyingAction,
  onRunUrls,
  onApplyFix,
  onCopyPrompt,
}: AuditPageProps): JSX.Element {
  const [selectedUrls, setSelectedUrls] = wp.element.useState<string[]>([homeUrl]);
  const [customUrl, setCustomUrl] = wp.element.useState('');
  const [statusFilter, setStatusFilter] = wp.element.useState<'all' | CheckStatus>('all');

  const toggleUrl = (url: string): void => {
    setSelectedUrls((prev) => (prev.includes(url) ? prev.filter((u) => u !== url) : [...prev, url]));
  };

  const handleAddCustomUrl = (): void => {
    const trimmed = customUrl.trim();
    if (!trimmed) {
      return;
    }
    if (!selectedUrls.includes(trimmed)) {
      setSelectedUrls((prev) => [...prev, trimmed]);
    }
    setCustomUrl('');
  };

  const checks: AuditCheckItem[] = snapshot?.checks ?? [];
  const profile = snapshot?.score.profile ?? 'blog';

  const filteredChecks = checks.filter((c) => (statusFilter === 'all' ? true : c.status === statusFilter));
  const failedCount = checks.filter((c) => c.status === 'fail').length;

  const statusBadge = (status: CheckStatus): JSX.Element => {
    if (status === 'pass') {
      return <span className="ag-badge ag-badge-pass">{wp.i18n.__('PASS', 'timelygp-agent-friendly')}</span>;
    }
    if (status === 'fail') {
      return <span className="ag-badge ag-badge-fail">{wp.i18n.__('FAIL', 'timelygp-agent-friendly')}</span>;
    }
    if (status === 'not_measured') {
      return (
        <span className="ag-badge ag-badge-warn">{wp.i18n.__('NOT MEASURED', 'timelygp-agent-friendly')}</span>
      );
    }
    return (
      <span className="ag-badge ag-badge-neutral">{wp.i18n.__('NOT APPLICABLE', 'timelygp-agent-friendly')}</span>
    );
  };

  const filterLabel = (st: 'all' | CheckStatus): string => {
    if (st === 'all') {
      return wp.i18n.sprintf(
        /* translators: %d: total number of checks. */
        wp.i18n.__('All (%d)', 'timelygp-agent-friendly'),
        checks.length
      );
    }
    if (st === 'fail') {
      return wp.i18n.__('FAIL', 'timelygp-agent-friendly');
    }
    if (st === 'pass') {
      return wp.i18n.__('PASS', 'timelygp-agent-friendly');
    }
    if (st === 'not_measured') {
      return wp.i18n.__('NOT MEASURED', 'timelygp-agent-friendly');
    }
    return wp.i18n.__('NOT APPLICABLE', 'timelygp-agent-friendly');
  };

  return (
    <div>
      {/* Scanner Bar — Zero Quotas */}
      <div className="ag-card">
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: '10px' }}>
          <div>
            <h2 className="ag-card-title" style={{ margin: 0 }}>
              {wp.i18n.__('Local Tier-1 Audit Scanner (No Page Quotas)', 'timelygp-agent-friendly')}
            </h2>
            <div style={{ fontSize: '12.5px', color: '#64748b' }}>
              {wp.i18n.sprintf(
                /* translators: %s: site home URL. */
                wp.i18n.__(
                  'Select your homepage and any published pages, posts, or products on %s to scan deterministically.',
                  'timelygp-agent-friendly'
                ),
                homeUrl
              )}
            </div>
          </div>
          <div style={{ display: 'flex', gap: '8px', flexWrap: 'wrap' }}>
            <button
              type="button"
              className="ag-btn ag-btn-primary"
              disabled={scanning || selectedUrls.length === 0}
              onClick={() => onRunUrls(selectedUrls)}
            >
              {scanning
                ? wp.i18n.__('Running Audit Loop…', 'timelygp-agent-friendly')
                : wp.i18n.sprintf(
                    /* translators: %d: number of selected URLs. */
                    wp.i18n.__('Scan Selected (%d)', 'timelygp-agent-friendly'),
                    selectedUrls.length
                  )}
            </button>
            {failedCount > 0 && (
              <button type="button" className="ag-btn ag-btn-dark" onClick={() => onCopyPrompt()}>
                {wp.i18n.sprintf(
                  /* translators: %d: number of failed checks. */
                  wp.i18n._n(
                    'Copy Prompt for %d Failed Check',
                    'Copy Prompt for All %d Failed Checks',
                    failedCount,
                    'timelygp-agent-friendly'
                  ),
                  failedCount
                )}
              </button>
            )}
          </div>
        </div>

        <div
          className="ag-url-picker"
          role="group"
          aria-label={wp.i18n.__('Selectable site URLs', 'timelygp-agent-friendly')}
        >
          {selectableUrls.map((item) => (
            <label
              key={item.url}
              style={{
                display: 'flex',
                alignItems: 'center',
                gap: '8px',
                padding: '4px 0',
                fontSize: '13px',
              }}
            >
              <input
                type="checkbox"
                checked={selectedUrls.includes(item.url)}
                onChange={() => toggleUrl(item.url)}
              />
              <span className="ag-badge ag-badge-neutral" style={{ textTransform: 'uppercase', fontSize: '10.5px' }}>
                {item.type}
              </span>
              <strong>{item.title}</strong>
              <span style={{ color: '#64748b', fontSize: '12px' }}>{item.url}</span>
            </label>
          ))}
        </div>

        <div style={{ display: 'flex', gap: '8px', alignItems: 'center', flexWrap: 'wrap' }}>
          <label htmlFor="ag-custom-url" className="ag-label" style={{ margin: 0 }}>
            {wp.i18n.__('Add another same-host URL:', 'timelygp-agent-friendly')}
          </label>
          <input
            id="ag-custom-url"
            type="url"
            className="ag-input"
            style={{ maxWidth: '420px' }}
            placeholder={`${homeUrl}sample-page/`}
            value={customUrl}
            onChange={(e) => setCustomUrl((e.target as HTMLInputElement).value)}
          />
          <button type="button" className="ag-btn" onClick={handleAddCustomUrl}>
            {wp.i18n.__('Add URL', 'timelygp-agent-friendly')}
          </button>
        </div>
      </div>

      {/* Results Matrix */}
      {snapshot ? (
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
              <h3 className="ag-card-title" style={{ margin: 0 }}>
                {wp.i18n.sprintf(
                  /* translators: %s: audited target URL. */
                  wp.i18n.__('Checklist Results for %s', 'timelygp-agent-friendly'),
                  snapshot.target_url
                )}
              </h3>
              <div style={{ fontSize: '12.5px', color: '#64748b' }}>
                {wp.i18n.sprintf(
                  /* translators: 1: overall numeric score or dash, 2: basis label, 3: UTC timestamp. */
                  wp.i18n.__('Score: %1$s · %2$s · Scanned %3$s UTC', 'timelygp-agent-friendly'),
                  snapshot.overall_score !== null ? String(snapshot.overall_score) : '—',
                  snapshot.score.basis_label,
                  snapshot.created_at
                )}
              </div>
            </div>

            <div style={{ display: 'flex', gap: '6px', flexWrap: 'wrap' }}>
              {(['all', 'fail', 'pass', 'not_measured', 'not_applicable'] as const).map((st) => (
                <button
                  key={st}
                  type="button"
                  className={`ag-btn ${statusFilter === st ? 'ag-btn-primary' : ''}`}
                  onClick={() => setStatusFilter(st)}
                >
                  {filterLabel(st)}
                </button>
              ))}
            </div>
          </div>

          <div className="ag-check-list">
            {filteredChecks.map((chk) => (
              <div
                key={chk.id}
                className={`ag-check-card ${chk.status === 'fail' ? 'is-fail' : chk.status === 'pass' ? 'is-pass' : ''}`}
              >
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: '10px', flexWrap: 'wrap' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '7px', flexWrap: 'wrap' }}>
                    {statusBadge(chk.status)}
                    <code style={{ fontWeight: 700 }}>{chk.id}</code>
                    <strong>{chk.title}</strong>
                    {chk.is_p0_cap && (
                      <span className="ag-badge ag-badge-fail">
                        {wp.i18n.__('P0 Cap 59', 'timelygp-agent-friendly')}
                      </span>
                    )}
                    <span className="ag-badge ag-badge-neutral">
                      {wp.i18n.sprintf(
                        /* translators: 1: pillar code, 2: weight points. */
                        wp.i18n.__('%1$s · %2$d pts', 'timelygp-agent-friendly'),
                        chk.pillar.toUpperCase(),
                        chk.weights[profile] ?? 0
                      )}
                    </span>
                  </div>

                  {chk.status === 'fail' && (
                    <div style={{ display: 'flex', gap: '6px', flexWrap: 'wrap' }}>
                      {chk.fix_action && (
                        <button
                          type="button"
                          className="ag-btn ag-btn-primary"
                          disabled={applyingAction === chk.fix_action}
                          onClick={() => onApplyFix(chk.fix_action as string)}
                        >
                          {applyingAction === chk.fix_action
                            ? wp.i18n.__('Applying…', 'timelygp-agent-friendly')
                            : chk.fix_action === 'configure_robots'
                              ? wp.i18n.__('Enable Open Bot Policy', 'timelygp-agent-friendly')
                              : chk.fix_action === 'enable_llms'
                                ? wp.i18n.__('Enable /llms.txt', 'timelygp-agent-friendly')
                                : wp.i18n.__('Create Draft Trust Pages', 'timelygp-agent-friendly')}
                        </button>
                      )}
                      <button type="button" className="ag-btn ag-btn-dark" onClick={() => onCopyPrompt(chk.id)}>
                        {wp.i18n.__('Copy AI Fix Prompt', 'timelygp-agent-friendly')}
                      </button>
                    </div>
                  )}
                </div>

                <div style={{ fontSize: '13.5px', color: '#334155', marginTop: '7px' }}>{chk.summary}</div>

                {chk.evidence && (
                  <pre className="ag-code-pre" style={{ fontSize: '11.5px', padding: '8px 11px' }}>
                    {chk.evidence}
                  </pre>
                )}

                {chk.status === 'fail' && chk.fix_hint && (
                  <div style={{ fontSize: '12.5px', color: '#0f766e', marginTop: '7px', fontWeight: 500 }}>
                    {wp.i18n.sprintf(
                      /* translators: %s: actionable remediation hint. */
                      wp.i18n.__('How to fix: %s', 'timelygp-agent-friendly'),
                      chk.fix_hint
                    )}
                  </div>
                )}
              </div>
            ))}
          </div>

          {/* Emerging Standards Section (Unscored) */}
          <div style={{ marginTop: '20px', borderTop: '1px solid #e2e8f0', paddingTop: '14px' }}>
            <h4 style={{ margin: '0 0 8px', fontSize: '14px' }}>
              {wp.i18n.__('Emerging Protocols (Informational · 0 Score Points)', 'timelygp-agent-friendly')}
            </h4>
            <div className="ag-check-list">
              {snapshot.score.emerging.map((em) => (
                <div key={em.id} className="ag-check-card" style={{ background: '#f8fafc' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                    <span className="ag-badge ag-badge-neutral">{em.badge}</span>
                    <strong>{em.title}</strong>
                  </div>
                  <div style={{ fontSize: '13px', color: '#475569', marginTop: '5px' }}>{em.summary}</div>
                </div>
              ))}
            </div>
          </div>
        </div>
      ) : (
        <div className="ag-card">
          <p style={{ margin: 0, fontSize: '14px', color: '#475569' }}>
            {wp.i18n.__(
              'No audit snapshots recorded yet. Click Scan Selected above to run your first deterministic check.',
              'timelygp-agent-friendly'
            )}
          </p>
        </div>
      )}

      {/* Recent Runs History */}
      {history.length > 0 && (
        <div className="ag-card">
          <h3 className="ag-card-title">
            {wp.i18n.__('Recent Audit Snapshots (Latest 20 Kept per URL)', 'timelygp-agent-friendly')}
          </h3>
          <table className="ag-table">
            <thead>
              <tr>
                <th>{wp.i18n.__('Target URL', 'timelygp-agent-friendly')}</th>
                <th>{wp.i18n.__('Scope', 'timelygp-agent-friendly')}</th>
                <th>{wp.i18n.__('Checklist Score', 'timelygp-agent-friendly')}</th>
                <th>{wp.i18n.__('Timestamp (UTC)', 'timelygp-agent-friendly')}</th>
              </tr>
            </thead>
            <tbody>
              {history.map((row) => (
                <tr key={row.id}>
                  <td>{row.target_url}</td>
                  <td>{row.scope}</td>
                  <td>
                    <strong>{row.overall_score !== null ? row.overall_score : '—'}</strong>
                  </td>
                  <td>{row.created_at}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
