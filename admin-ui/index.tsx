import { App } from './App';

function mountTimelygpAgentFriendlyAdmin(): void {
  const rootEl = document.getElementById('timelygp-agent-friendly-admin-root');
  if (!rootEl || !window.wp || !window.wp.element) {
    return;
  }

  const el = window.wp.element.createElement(App, null);
  if (typeof window.wp.element.createRoot === 'function') {
    window.wp.element.createRoot(rootEl).render(el);
  } else if (typeof window.wp.element.render === 'function') {
    window.wp.element.render(el, rootEl);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', mountTimelygpAgentFriendlyAdmin);
} else {
  mountTimelygpAgentFriendlyAdmin();
}
