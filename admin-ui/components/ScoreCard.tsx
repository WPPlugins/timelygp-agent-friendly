import type { AuditSnapshot } from '../types';

interface ScoreCardProps {
  snapshot: AuditSnapshot | null;
  defaultDisclaimer: string;
  scanning: boolean;
  onRunQuickScan: () => void;
}

export function ScoreCard({ snapshot, defaultDisclaimer, scanning, onRunQuickScan }: ScoreCardProps): JSX.Element {
  const scoreData = snapshot?.score ?? null;
  const overall = scoreData?.overall_score ?? null;
  const pct = overall !== null ? Math.max(0, Math.min(100, overall)) : 0;
  const ringColor =
    overall === null
      ? '#cbd5e1'
      : scoreData?.cap_applied || overall <= 59
        ? '#d97706'
        : '#0d9488';

  const ringStyle = {
    background: `conic-gradient(${ringColor} 0% ${pct}%, #e2e8f0 ${pct}% 100%)`,
  };

  const scoreAriaLabel =
    overall !== null
      ? wp.i18n.sprintf(
          /* translators: %d: numeric checklist score out of 100. */
          wp.i18n.__('TimelyGP Agent Friendly checklist score: %d', 'timelygp-agent-friendly'),
          overall
        )
      : wp.i18n.__('TimelyGP Agent Friendly checklist score: not scanned yet', 'timelygp-agent-friendly');

  return (
    <div className="ag-card" style={{ textAlign: 'center' }}>
      <div className="ag-score-ring" style={ringStyle} role="img" aria-label={scoreAriaLabel}>
        <div className="ag-score-inner">
          <div className="ag-score-num">{overall !== null ? String(overall) : '—'}</div>
          <div className="ag-score-sub">
            {scoreData
              ? wp.i18n.sprintf(
                  /* translators: %s: active site profile code (BLOG, SAAS, WOOCOMMERCE). */
                  wp.i18n.__('Profile: %s', 'timelygp-agent-friendly'),
                  scoreData.profile.toUpperCase()
                )
              : wp.i18n.__('Not Scanned', 'timelygp-agent-friendly')}
          </div>
        </div>
      </div>

      <h2 className="ag-card-title" style={{ marginBottom: '4px' }}>
        {wp.i18n.__('TimelyGP Agent Friendly Checklist Score', 'timelygp-agent-friendly')}
      </h2>

      {scoreData ? (
        <div style={{ fontSize: '12.5px', fontWeight: 600, color: '#334155', marginBottom: '6px' }}>
          {scoreData.basis_label}
          {scoreData.unmeasured_percent > 0
            ? ' ' +
              wp.i18n.sprintf(
                /* translators: %d: percentage of applicable checklist weight that could not be measured. */
                wp.i18n.__('(%d%% weight unmeasured)', 'timelygp-agent-friendly'),
                scoreData.unmeasured_percent
              )
            : ''}
        </div>
      ) : (
        <div style={{ fontSize: '12.5px', color: '#64748b', marginBottom: '8px' }}>
          {wp.i18n.__(
            "Run a local scan to evaluate your site against TimelyGP Agent Friendly's deterministic checklist.",
            'timelygp-agent-friendly'
          )}
        </div>
      )}

      <div className="ag-disclaimer">{scoreData?.disclaimer ?? defaultDisclaimer}</div>

      {scoreData?.cap_status === 'capped_at_59' && (
        <div className="ag-alert ag-alert-danger" style={{ textAlign: 'left', fontSize: '12.5px' }}>
          <strong>
            {wp.i18n.sprintf(
              /* translators: %s: comma-separated P0 check IDs. */
              wp.i18n.__('P0 Hard Cap 59 Active (%s):', 'timelygp-agent-friendly'),
              scoreData.p0_failed_ids.join(', ')
            )}
          </strong>{' '}
          {wp.i18n.__(
            'If AI assistants cannot access your page or content only appears after JavaScript runs, they cannot read your site—so the score stays at or below 59 until resolved.',
            'timelygp-agent-friendly'
          )}
        </div>
      )}

      {scoreData?.cap_status === 'unknown' && (
        <div className="ag-alert ag-alert-warn" style={{ textAlign: 'left', fontSize: '12.5px' }}>
          <strong>{wp.i18n.__('Cap status unknown:', 'timelygp-agent-friendly')}</strong>{' '}
          {wp.i18n.sprintf(
            /* translators: %s: comma-separated P0 check IDs. */
            wp.i18n.__('Core access/SSR check (%s) could not be measured via local loopback.', 'timelygp-agent-friendly'),
            scoreData.p0_unmeasured_ids.join(', ')
          )}
        </div>
      )}

      {scoreData?.policy_note && (
        <div className="ag-alert ag-alert-warn" style={{ textAlign: 'left', fontSize: '12.5px' }}>
          <strong>{wp.i18n.__('Custom Policy:', 'timelygp-agent-friendly')}</strong> {scoreData.policy_note}
        </div>
      )}

      <button
        type="button"
        className="ag-btn ag-btn-primary"
        style={{ width: '100%', justifyContent: 'center', marginBottom: '12px' }}
        disabled={scanning}
        onClick={onRunQuickScan}
      >
        {scanning
          ? wp.i18n.__('Scanning Homepage…', 'timelygp-agent-friendly')
          : snapshot
            ? wp.i18n.__('Re-Scan Homepage Now', 'timelygp-agent-friendly')
            : wp.i18n.__('Run First Local Scan', 'timelygp-agent-friendly')}
      </button>

      {scoreData && (
        <div className="ag-pillar-list">
          {(['find', 'read', 'act', 'pay'] as const).map((key) => {
            const p = scoreData.pillars[key];
            return (
              <div key={key} className="ag-pillar-row">
                <span>{p.label}</span>
                <strong>
                  {p.status === 'not_applicable'
                    ? wp.i18n.__('Not applicable', 'timelygp-agent-friendly')
                    : p.status === 'not_measured'
                      ? wp.i18n.__('Not measured', 'timelygp-agent-friendly')
                      : wp.i18n.sprintf(
                          /* translators: 1: earned weight, 2: measured weight, 3: passed checks, 4: measured checks. */
                          wp.i18n.__('%1$d/%2$d pts (%3$d/%4$d pass)', 'timelygp-agent-friendly'),
                          p.earned_weight,
                          p.measured_weight,
                          p.passed_checks,
                          p.measured_checks
                        )}
                </strong>
              </div>
            );
          })}
          <div
            className="ag-pillar-row"
            style={{ borderTop: '1px dashed #cbd5e1', paddingTop: '7px', marginTop: '3px', color: '#64748b' }}
          >
            <span>{wp.i18n.__('Emerging (Unscored)', 'timelygp-agent-friendly')}</span>
            <span>WebMCP · ARD · UCP</span>
          </div>
        </div>
      )}
    </div>
  );
}
