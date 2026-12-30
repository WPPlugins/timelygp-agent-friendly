interface PreviewModalProps {
  title: string;
  subtitle?: string;
  content: string;
  onClose: () => void;
}

export function PreviewModal({ title, subtitle, content, onClose }: PreviewModalProps): JSX.Element {
  const [copied, setCopied] = wp.element.useState(false);

  const handleCopy = (): void => {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(content).then(() => {
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
      });
    }
  };

  return (
    <div className="ag-modal-backdrop" role="dialog" aria-modal="true" aria-label={title}>
      <div className="ag-modal">
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '12px' }}>
          <div>
            <h3 style={{ margin: 0, fontSize: '16px' }}>{title}</h3>
            {subtitle && <div style={{ fontSize: '12.5px', color: '#64748b', marginTop: '2px' }}>{subtitle}</div>}
          </div>
          <button
            type="button"
            className="ag-btn"
            onClick={onClose}
            aria-label={wp.i18n.__('Close modal', 'timelygp-agent-friendly')}
          >
            {wp.i18n.__('Close', 'timelygp-agent-friendly')}
          </button>
        </div>

        <div className="ag-modal-body">
          <pre className="ag-code-pre">{content}</pre>
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px' }}>
          <button type="button" className="ag-btn ag-btn-primary" onClick={handleCopy}>
            {copied
              ? wp.i18n.__('Copied to Clipboard', 'timelygp-agent-friendly')
              : wp.i18n.__('Copy Text', 'timelygp-agent-friendly')}
          </button>
          <button type="button" className="ag-btn" onClick={onClose}>
            {wp.i18n.__('Done', 'timelygp-agent-friendly')}
          </button>
        </div>
      </div>
    </div>
  );
}
