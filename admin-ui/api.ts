import type {
  AdminBootConfig,
  TimelygpAgentFriendlySettings,
  AuditHistoryRow,
  AuditSnapshot,
  ConflictReport,
  EffectiveProfile,
  KnownBots,
  RobotsVerification,
  SelectableUrl,
} from './types';

function getConfig(): AdminBootConfig {
  if (window.TIMELYGP_AGENT_FRIENDLY_ADMIN) {
    return window.TIMELYGP_AGENT_FRIENDLY_ADMIN;
  }
  return {
    restRoot: '/wp-json/timelygp-agent-friendly/v1',
    nonce: '',
    homeUrl: window.location.origin + '/',
    version: '0.1.0',
    apiVersion: '1.0.0',
    initialView: 'dashboard',
    disclaimer: "This is TimelyGP Agent Friendly's own technical checklist — not a Google or AI platform ranking.",
  };
}

async function requestJson<T>(path: string, method: 'GET' | 'POST' = 'GET', body?: unknown): Promise<T> {
  const cfg = getConfig();
  const base = cfg.restRoot.replace(/\/$/, '');
  const res = await fetch(`${base}${path}`, {
    method,
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': cfg.nonce,
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const errMessage =
      typeof (data as { message?: string })?.message === 'string'
        ? (data as { message: string }).message
        : `Request failed with HTTP ${res.status}`;
    throw new Error(errMessage);
  }
  return data as T;
}

export const timelygpAgentFriendlyApi = {
  config: getConfig,

  fetchLatestAudit(): Promise<{
    latest: AuditSnapshot | null;
    history: AuditHistoryRow[];
    selectable_urls: SelectableUrl[];
  }> {
    return requestJson('/audit/latest');
  },

  runAudit(urls: string[]): Promise<{
    ok: boolean;
    run_id: number;
    latest: AuditSnapshot;
    snapshots: AuditSnapshot[];
    rejected_urls: string[];
    history: AuditHistoryRow[];
  }> {
    return requestJson('/audit/run', 'POST', { urls });
  },

  fetchSettings(): Promise<{
    settings: TimelygpAgentFriendlySettings;
    resolved_profile: EffectiveProfile;
    known_bots: KnownBots;
  }> {
    return requestJson('/settings');
  },

  saveSettings(settings: Partial<TimelygpAgentFriendlySettings>): Promise<{
    ok: boolean;
    settings: TimelygpAgentFriendlySettings;
    resolved_profile: EffectiveProfile;
    robots_verification: RobotsVerification | null;
  }> {
    return requestJson('/settings', 'POST', settings);
  },

  fetchConflicts(): Promise<ConflictReport> {
    return requestJson('/conflicts');
  },

  previewFix(type: 'robots' | 'llms', settings?: Partial<TimelygpAgentFriendlySettings>): Promise<{
    ok: boolean;
    type: 'robots' | 'llms';
    preview: string;
    live_status?: RobotsVerification;
  }> {
    return requestJson('/fix/preview', 'POST', { type, settings });
  },

  applyFix(payload: { action: string; bot_policy?: string; robots_mode?: string }): Promise<{
    ok: boolean;
    message: string;
    settings?: TimelygpAgentFriendlySettings;
    robots_verification?: RobotsVerification | null;
    created?: Array<{ title: string; post_id: number; edit_url: string }>;
  }> {
    return requestJson('/fix/apply', 'POST', payload);
  },

  generatePrompt(checkId?: string, targetUrl?: string): Promise<{ ok: boolean; prompt: string }> {
    return requestJson('/prompt/generate', 'POST', {
      check_id: checkId ?? null,
      target_url: targetUrl ?? null,
    });
  },
};
