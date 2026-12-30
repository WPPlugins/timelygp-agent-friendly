export type SiteProfile = 'auto' | 'blog' | 'saas' | 'woocommerce';
export type EffectiveProfile = 'blog' | 'saas' | 'woocommerce';
export type BotPolicy = 'none' | 'open' | 'balanced_commerce' | 'strict_custom';
export type RobotsMode = 'suggest' | 'active';
export type CheckStatus = 'pass' | 'fail' | 'not_applicable' | 'not_measured' | 'emerging';

export interface TimelygpAgentFriendlySettings {
  site_profile: SiteProfile;
  actionable_site_declared: boolean;
  robots_enabled: boolean;
  robots_mode: RobotsMode;
  bot_policy: BotPolicy;
  custom_blocked_bots: string[];
  content_signal_enabled: boolean;
  llms_enabled: boolean;
  llms_post_types: string[];
  llms_max_items: number;
  link_headers_enabled: boolean;
  delete_data_on_uninstall: boolean;
}

export interface KnownBots {
  live_agents: string[];
  search_crawlers: string[];
  training_crawlers: string[];
}

export interface PillarSummary {
  label: string;
  score: number | null;
  status: 'measured' | 'not_measured' | 'not_applicable';
  earned_weight: number;
  measured_weight: number;
  applicable_weight: number;
  unmeasured_weight: number;
  applicable_checks: number;
  measured_checks: number;
  passed_checks: number;
  failed_checks: number;
  unmeasured_checks: number;
  not_applicable_checks: number;
}

export interface EmergingItem {
  id: string;
  title: string;
  badge: string;
  summary: string;
}

export interface ScoreBreakdown {
  overall_score: number | null;
  raw_score: number | null;
  grade: string | null;
  grade_suppressed: boolean;
  profile: EffectiveProfile;
  disclaimer: string;
  basis_label: string;
  applicable_checks: number;
  measured_checks: number;
  passed_checks: number;
  failed_checks: number;
  not_measured_checks: number;
  not_applicable_checks: number;
  applicable_weight: number;
  measured_weight: number;
  earned_weight: number;
  unmeasured_weight: number;
  unmeasured_percent: number;
  cap_status: 'clear' | 'capped_at_59' | 'unknown' | 'owner_strict_policy';
  cap_applied: boolean;
  p0_failed_ids: string[];
  p0_unmeasured_ids: string[];
  policy_note: string | null;
  pillars: Record<'find' | 'read' | 'act' | 'pay', PillarSummary>;
  emerging: EmergingItem[];
}

export interface AuditCheckItem {
  id: string;
  title: string;
  pillar: 'find' | 'read' | 'act' | 'pay' | 'emerging';
  status: CheckStatus;
  weights: Record<EffectiveProfile, number>;
  is_p0_cap: boolean;
  summary: string;
  evidence: string;
  fix_hint: string;
  fix_action: string | null;
}

export interface AuditSnapshot {
  id: number;
  post_id: number | null;
  target_url: string;
  run_id: number;
  scope: string;
  overall_score: number | null;
  grade: string | null;
  score: ScoreBreakdown;
  checks: AuditCheckItem[];
  created_at: string;
}

export interface AuditHistoryRow {
  id: number;
  post_id: number | null;
  target_url: string;
  run_id: number;
  scope: string;
  overall_score: number | null;
  grade: string | null;
  created_at: string;
}

export interface SelectableUrl {
  title: string;
  url: string;
  type: string;
}

export interface ConflictNotice {
  level: 'warning' | 'info';
  code: string;
  message: string;
}

export interface ConflictReport {
  coexistence_ok: boolean;
  seo_plugins: string[];
  cache_layers: string[];
  page_builders: string[];
  cloudflare_detected: boolean;
  woocommerce_active: boolean;
  physical_robots_txt: boolean;
  physical_llms_txt: boolean;
  external_llms_provider: string | null;
  notices: ConflictNotice[];
}

export interface RobotsVerification {
  reachable: boolean;
  has_physical_file: boolean;
  subdirectory_install?: boolean;
  wp_filter_active?: boolean;
  marker_found: boolean;
  status: number;
  body: string;
  message: string;
}

export interface AdminBootConfig {
  restRoot: string;
  nonce: string;
  homeUrl: string;
  version: string;
  apiVersion: string;
  initialView: 'dashboard' | 'audit';
  disclaimer: string;
}

declare global {
  const wp: {
    element: {
      createElement: (type: unknown, props?: Record<string, unknown> | null, ...children: unknown[]) => JSX.Element;
      Fragment: unknown;
      createRoot?: (container: Element) => { render: (el: JSX.Element) => void };
      render?: (el: JSX.Element, container: Element) => void;
      useState: <T>(initial: T | (() => T)) => [T, (next: T | ((prev: T) => T)) => void];
      useEffect: (effect: () => void | (() => void), deps?: readonly unknown[]) => void;
      useMemo: <T>(factory: () => T, deps: readonly unknown[]) => T;
    };
    i18n: {
      __: (text: string, domain?: string) => string;
      _n: (single: string, plural: string, number: number, domain?: string) => string;
      sprintf: (format: string, ...args: unknown[]) => string;
    };
  };

  interface Window {
    wp: typeof wp;
    TIMELYGP_AGENT_FRIENDLY_ADMIN?: AdminBootConfig;
  }

  namespace JSX {
    interface Element {}
    interface IntrinsicElements {
      [elemName: string]: {
        onChange?: (e: Event) => void;
        onClick?: (e: MouseEvent) => void;
        [prop: string]: unknown;
      };
    }
  }
}
