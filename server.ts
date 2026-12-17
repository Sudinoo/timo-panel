import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import express, { type Request, type Response } from 'express';
import { translate, type Lang } from './src/i18n.js';
import { buildXlsxBuffer } from './src/xlsx.js';
import { buildPhpPanelZip } from './src/zip.js';

interface BotUser {
  telegram_id: string;
  username: string;
  first_name: string;
  last_name: string;
  phone_number: string;
  verified_at: string;
  created_at: string;
}

interface AutoReply {
  id: number;
  keyword: string;
  match_type: 'exact' | 'contains';
  reply_type: 'text' | 'channel_post';
  reply_text: string | null;
  source_chat: string | null;
  source_message_id: number | null;
  is_active: boolean;
}

interface SignalMember {
  id: number;
  phone_number: string | null;
  telegram_id: string | null;
  full_name: string | null;
  is_active: boolean;
  created_at: string;
  updated_at: string;
}

interface SignalReport {
  active: number;
  targeted: number;
  sent: number;
  failed: number;
  unresolved: number;
  sample_error: string | null;
}

interface PanelAdmin {
  id: number;
  username: string;
  display_name: string;
  telegram_id: string | null;
  password_hash: string;
  role: 'superadmin' | 'admin';
  is_active: boolean;
  last_login_at: string;
}

interface BotAdminEntry {
  telegram_id: string;
  label: string;
  note: string;
  added_at: string;
}

interface AuditLog {
  id: number;
  admin_username: string;
  action: string;
  target: string;
  details_json: string | null;
  ip_address: string;
  created_at: string;
}

interface PanelConfig {
  panel_title: string;
  timezone: string;
  video_channel: string;
  video_message_id: number;
  results_channel_link: string;
  admin_telegram_ids: string;
  supabase_url: string;
  supabase_service_key: string;
  telegram_bot_token: string;
}

interface BotLiveStatus {
  configured: boolean;
  online: boolean;
  botInfo: { id?: number; username?: string; first_name?: string } | null;
  botError: string | null;
  latencyMs: number | null;
  webhookInfo: {
    url?: string;
    pending_update_count?: number;
    last_error_date?: number;
    last_error_message?: string;
  } | null;
  webhookError: string | null;
  supabaseOk: boolean;
  supabaseLatencyMs: number | null;
}

const nowIso = (offsetHours = 0): string =>
  new Date(Date.now() + offsetHours * 3600_000).toISOString();

const config: PanelConfig = {
  panel_title: process.env.PANEL_TITLE || 'Timo Bot Admin',
  timezone: process.env.TIMEZONE || 'Asia/Tehran',
  video_channel: process.env.VIDEO_CHANNEL || '@timovid',
  video_message_id: Math.max(1, Number(process.env.VIDEO_MESSAGE_ID || 2)),
  results_channel_link: process.env.RESULTS_CHANNEL_LINK || 'https://t.me/timoresults',
  admin_telegram_ids: process.env.ADMIN_TELEGRAM_IDS || '6249628261',
  supabase_url: (process.env.SUPABASE_URL || '').replace(/\/+$/, ''),
  supabase_service_key: process.env.SUPABASE_SERVICE_KEY || '',
  telegram_bot_token: process.env.TELEGRAM_BOT_TOKEN || '',
};

let users: BotUser[] = [
  {
    telegram_id: '6249628261',
    username: 'sara_rahimi',
    first_name: 'سارا',
    last_name: 'رحیمی',
    phone_number: '+989123456789',
    verified_at: nowIso(-2),
    created_at: nowIso(-24),
  },
  {
    telegram_id: '8457904979',
    username: 'ali_mohammadi',
    first_name: 'علی',
    last_name: 'محمدی',
    phone_number: '+989351122334',
    verified_at: nowIso(-5),
    created_at: nowIso(-48),
  },
  {
    telegram_id: '5190342211',
    username: 'niloofar_k',
    first_name: 'نیلوفر',
    last_name: 'کریمی',
    phone_number: '+989198877665',
    verified_at: nowIso(-18),
    created_at: nowIso(-72),
  },
  {
    telegram_id: '7741290045',
    username: '',
    first_name: 'امیرحسین',
    last_name: 'موسوی',
    phone_number: '+989105544332',
    verified_at: nowIso(-36),
    created_at: nowIso(-96),
  },
  {
    telegram_id: '4029183376',
    username: 'mahsa_design',
    first_name: 'مهسا',
    last_name: 'حسینی',
    phone_number: '+989367788990',
    verified_at: nowIso(-80),
    created_at: nowIso(-140),
  },
];

let nextReplyId = 3;
let autoReplies: AutoReply[] = [
  {
    id: 1,
    keyword: 'قیمت',
    match_type: 'contains',
    reply_type: 'text',
    reply_text: 'سلام! برای مشاهده تعرفه‌ها و پلن‌ها به پیام پین‌شده کانال مراجعه کنید.',
    source_chat: null,
    source_message_id: null,
    is_active: true,
  },
  {
    id: 2,
    keyword: 'آموزش',
    match_type: 'exact',
    reply_type: 'channel_post',
    reply_text: 'ویدیوی آموزش کامل استفاده از ربات تیمو',
    source_chat: '@timovid',
    source_message_id: 2,
    is_active: true,
  },
];

let nextSignalMemberId = 4;
let signalMembers: SignalMember[] = [
  {
    id: 1,
    full_name: 'سارا رحیمی',
    phone_number: '+989123456789',
    telegram_id: '6249628261',
    is_active: true,
    created_at: nowIso(-12),
    updated_at: nowIso(-12),
  },
  {
    id: 2,
    full_name: 'علی محمدی',
    phone_number: '+989351122334',
    telegram_id: '8457904979',
    is_active: true,
    created_at: nowIso(-24),
    updated_at: nowIso(-24),
  },
  {
    id: 3,
    full_name: 'محمد حسینی',
    phone_number: '+989120001122',
    telegram_id: null,
    is_active: true,
    created_at: nowIso(-48),
    updated_at: nowIso(-48),
  },
];

const hashPw = (pw: string): string =>
  crypto.createHash('sha256').update(`timo:${pw}`).digest('hex');

let nextAdminId = 2;
let admins: PanelAdmin[] = [
  {
    id: 1,
    username: 'admin',
    display_name: 'مدیر کل تیمو',
    telegram_id: '6249628261',
    password_hash: hashPw('admin123456'),
    role: 'superadmin',
    is_active: true,
    last_login_at: nowIso(-1),
  },
];

const botAdminDirectory = new Map<string, { label: string; note: string; added_at: string }>([
  ['6249628261', { label: 'مدیر اصلی ربات', note: 'دسترسی کامل به گزارش‌ها و دستورات', added_at: nowIso(-24) }],
]);

function parseBotAdminIds(raw: string): string[] {
  const seen = new Set<string>();
  const out: string[] = [];
  for (const part of raw.trim().split(/[\s,;]+/)) {
    const clean = part.trim();
    if (/^\d{4,20}$/.test(clean) && !seen.has(clean)) {
      seen.add(clean);
      out.push(clean);
    }
  }
  return out;
}

function getBotAdminsList(): BotAdminEntry[] {
  return parseBotAdminIds(config.admin_telegram_ids).map((id) => {
    const meta = botAdminDirectory.get(id);
    return {
      telegram_id: id,
      label: meta?.label || '',
      note: meta?.note || '',
      added_at: meta?.added_at || '',
    };
  });
}

function saveBotAdminsList(entries: BotAdminEntry[]): void {
  const ids: string[] = [];
  const seen = new Set<string>();
  botAdminDirectory.clear();
  for (const entry of entries) {
    const id = entry.telegram_id.trim();
    if (!/^\d{4,20}$/.test(id) || seen.has(id)) continue;
    seen.add(id);
    ids.push(id);
    botAdminDirectory.set(id, {
      label: entry.label.trim().slice(0, 80),
      note: entry.note.trim().slice(0, 160),
      added_at: entry.added_at.trim() || nowIso(),
    });
  }
  config.admin_telegram_ids = ids.join(',');
}

function countActiveSuperadmins(): number {
  return admins.filter((a) => a.role === 'superadmin' && a.is_active).length;
}

let nextAuditId = 3;
const auditLogs: AuditLog[] = [
  {
    id: 2,
    admin_username: 'admin',
    action: 'login_success',
    target: '',
    details_json: null,
    ip_address: '127.0.0.1',
    created_at: nowIso(-1),
  },
  {
    id: 1,
    admin_username: 'admin',
    action: 'system_installed',
    target: '@timo_bot',
    details_json: '{"mode":"preview"}',
    ip_address: '127.0.0.1',
    created_at: nowIso(-24),
  },
];

function logAudit(
  adminUsername: string,
  action: string,
  target = '',
  details: Record<string, unknown> | null = null,
  ip = '127.0.0.1'
): void {
  auditLogs.unshift({
    id: nextAuditId++,
    admin_username: adminUsername || 'system',
    action,
    target,
    details_json: details ? JSON.stringify(details) : null,
    ip_address: ip,
    created_at: nowIso(),
  });
}

function parseCookies(req: Request): Record<string, string> {
  const header = req.headers.cookie || '';
  const out: Record<string, string> = {};
  for (const part of header.split(';')) {
    const idx = part.indexOf('=');
    if (idx > 0) {
      const k = part.slice(0, idx).trim();
      const v = part.slice(idx + 1).trim();
      try {
        out[k] = decodeURIComponent(v);
      } catch {
        out[k] = v;
      }
    }
  }
  return out;
}

function e(val: unknown): string {
  return String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

function safeExternalUrl(raw: string): string | null {
  const trimmed = raw.trim();
  if (!/^https?:\/\//i.test(trimmed)) return null;
  try {
    const u = new URL(trimmed);
    return u.host ? u.toString() : null;
  } catch {
    return null;
  }
}

function maskSecret(val: string): string {
  const t = val.trim();
  if (!t) return '';
  if (t.length <= 10) return '*'.repeat(t.length);
  return `${t.slice(0, 5)}${'*'.repeat(8)}${t.slice(-4)}`;
}

function formatTs(iso: string, tz: string): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  try {
    const parts = new Intl.DateTimeFormat('sv-SE', {
      timeZone: tz || 'Asia/Tehran',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    }).formatToParts(d);
    const get = (t: string) => parts.find((p) => p.type === t)?.value ?? '00';
    return `${get('year')}-${get('month')}-${get('day')} ${get('hour')}:${get('minute')}`;
  } catch {
    return d.toISOString().slice(0, 16).replace('T', ' ');
  }
}

function resolveLang(req: Request, res: Response): Lang {
  const qLang = typeof req.query.lang === 'string' ? req.query.lang.trim().toLowerCase() : '';
  if (qLang === 'fa' || qLang === 'en') {
    res.cookie('timo_lang', qLang, { maxAge: 31536000 * 1000, httpOnly: true, sameSite: 'lax', path: '/' });
    return qLang;
  }
  const cookies = parseCookies(req);
  if (cookies.timo_lang === 'fa' || cookies.timo_lang === 'en') {
    return cookies.timo_lang;
  }
  return 'fa';
}

function resolveTheme(req: Request): 'light' | 'dark' {
  const cookies = parseCookies(req);
  return cookies.timo_theme === 'dark' ? 'dark' : 'light';
}

function langSwitchUrl(req: Request, targetLang: Lang): string {
  const basePath = req.path === '/' ? '/index.php' : req.path;
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(req.query)) {
    if (typeof v === 'string') params.set(k, v);
  }
  params.set('lang', targetLang);
  return `${basePath}?${params.toString()}`;
}

function renderLangSwitcher(req: Request, lang: Lang): string {
  const label = e(translate(lang, 'header.language'));
  const faUrl = e(langSwitchUrl(req, 'fa'));
  const enUrl = e(langSwitchUrl(req, 'en'));
  return `<div class="header-control">
    <label class="sr-only" for="timo-lang-select">${label}</label>
    <select id="timo-lang-select" class="select select-compact" aria-label="${label}" data-lang-switcher="1">
      <option value="${faUrl}"${lang === 'fa' ? ' selected' : ''}>فارسی</option>
      <option value="${enUrl}"${lang === 'en' ? ' selected' : ''}>English</option>
    </select>
  </div>`;
}

function renderThemeToggle(lang: Lang): string {
  const darkLabel = e(translate(lang, 'theme.dark'));
  const lightLabel = e(translate(lang, 'theme.light'));
  const ariaLabel = e(translate(lang, 'theme.toggle'));
  return `<button type="button" class="btn btn-sm theme-toggle-btn" id="timo-theme-toggle" aria-label="${ariaLabel}" data-label-dark="${darkLabel}" data-label-light="${lightLabel}">
    <span class="theme-icon theme-icon-sun" aria-hidden="true">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="4"></circle>
        <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>
      </svg>
    </span>
    <span class="theme-icon theme-icon-moon" aria-hidden="true">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
      </svg>
    </span>
    <span class="theme-toggle-text">${darkLabel}</span>
  </button>`;
}

const themeHeadScript = `<script>(function(){try{var t=localStorage.getItem('timo_theme');if(t!=='dark'&&t!=='light'){var m=document.cookie.match(/(?:^|; )timo_theme=(dark|light)/);t=m?m[1]:(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');}document.documentElement.setAttribute('data-theme',t);window.__TIMO_COOKIE_PATH__='/';}catch(e){}})();</script>`;

function hasLiveSupabase(): boolean {
  return Boolean(config.supabase_url && config.supabase_service_key);
}

async function supabaseFetch(pathWithQuery: string, init: RequestInit = {}): Promise<{ data: unknown; total: number }> {
  const url = `${config.supabase_url}/rest/v1/${pathWithQuery.replace(/^\/+/, '')}`;
  const headers: Record<string, string> = {
    apikey: config.supabase_service_key,
    Authorization: `Bearer ${config.supabase_service_key}`,
    Accept: 'application/json',
    ...((init.headers as Record<string, string>) || {}),
  };
  const resp = await fetch(url, { ...init, headers });
  const text = await resp.text();
  const data = text ? JSON.parse(text) : null;
  if (!resp.ok) {
    throw new Error((data && data.message) || `Supabase HTTP ${resp.status}`);
  }
  const range = resp.headers.get('content-range') || '';
  const match = /\/(\d+)$/.exec(range);
  const total = match ? Number(match[1]) : Array.isArray(data) ? data.length : 0;
  return { data, total };
}

async function callTelegramApi(token: string, method: string, payload: Record<string, unknown> = {}): Promise<Record<string, unknown>> {
  const url = `https://api.telegram.org/bot${token}/${method}`;
  const resp = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
    signal: AbortSignal.timeout(8000),
  });
  const decoded = (await resp.json().catch(() => null)) as { ok?: boolean; result?: Record<string, unknown>; description?: string } | null;
  if (!resp.ok || !decoded || !decoded.ok) {
    throw new Error(decoded?.description || `Telegram HTTP ${resp.status}`);
  }
  return decoded.result ?? {};
}

function normalizeDigits(input: string): string {
  const persian = '۰۱۲۳۴۵۶۷۸۹';
  const arabic = '٠١٢٣٤٥٦٧٨٩';
  return input.replace(/[۰-۹٠-٩]/g, (ch) => {
    const pIdx = persian.indexOf(ch);
    if (pIdx !== -1) return String(pIdx);
    const aIdx = arabic.indexOf(ch);
    return aIdx !== -1 ? String(aIdx) : ch;
  });
}

function normalizePhone(raw: string | null | undefined): string | null {
  if (!raw) return null;
  const ascii = normalizeDigits(raw.trim());
  if (!ascii) return null;
  let digits = ascii.replace(/\D+/g, '');
  if (!digits || digits.length < 7 || digits.length > 16) return null;
  if (digits.startsWith('00')) digits = digits.slice(2);
  let m = /^0(9\d{9})$/.exec(digits);
  if (m) return `+98${m[1]}`;
  m = /^(9\d{9})$/.exec(digits);
  if (m) return `+98${m[1]}`;
  m = /^98(9\d{9})$/.exec(digits);
  if (m) return `+98${m[1]}`;
  return `+${digits}`;
}

function buildPhoneLookupCandidates(phone: string): string[] {
  const norm = normalizePhone(phone);
  if (!norm) return [];
  const digits = norm.slice(1);
  const cands = [norm, digits];
  const m = /^98(9\d{9})$/.exec(digits);
  if (m) {
    cands.push(`0${m[1]}`, m[1]);
  }
  return Array.from(new Set(cands));
}

function parseSignalBulkLines(raw: string): Array<{ full_name: string | null; phone_number: string | null; telegram_id: string | null }> {
  const lines = raw.split(/\r?\n/);
  const items: Array<{ full_name: string | null; phone_number: string | null; telegram_id: string | null }> = [];
  for (const line of lines) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const parts = trimmed.split(/[|,;\t]+/);
    let fullName: string | null = null;
    let phone: string | null = null;
    let tgId: string | null = null;

    for (const part of parts) {
      const token = part.trim();
      if (!token) continue;
      const ascii = normalizeDigits(token);
      const looksLikePhone =
        ascii.startsWith('+') ||
        ascii.startsWith('00') ||
        ascii.startsWith('09') ||
        (ascii.startsWith('0') && ascii.replace(/\D+/g, '').length >= 9) ||
        (/^[\d\s().+-]{10,20}$/.test(ascii) && ascii.includes('+')) ||
        (/^[\d\s()-]{10,18}$/.test(ascii) && /[\s()-]/.test(ascii));

      if (looksLikePhone && !phone) {
        const norm = normalizePhone(ascii);
        if (norm) {
          phone = norm;
          continue;
        }
      }
      if (!tgId && /^\d{4,20}$/.test(ascii)) {
        if (/^(0?9\d{9}|989\d{9})$/.test(ascii) && !phone) {
          phone = normalizePhone(ascii);
        } else {
          tgId = ascii;
        }
        continue;
      }
      if (!phone) {
        const maybe = normalizePhone(ascii);
        if (maybe && /^[\d\s+().-]+$/.test(ascii)) {
          phone = maybe;
          continue;
        }
      }
      fullName = fullName ? `${fullName} ${token}` : token;
    }

    if (phone || tgId) {
      items.push({ full_name: fullName, phone_number: phone, telegram_id: tgId });
    }
  }
  return items;
}

function parseChannelPostLink(raw: string): { source_chat: string; source_message_id: number } | null {
  const trimmed = raw.trim();
  if (!trimmed) return null;
  let m = /^(?:https?:\/\/)?(?:t\.me|telegram\.me)\/([A-Za-z0-9_]{3,})\/(\d+)(?:\?.*)?$/i.exec(trimmed);
  if (m) return { source_chat: `@${m[1]}`, source_message_id: Number(m[2]) };
  m = /^@([A-Za-z0-9_]{3,})\/(\d+)$/.exec(trimmed);
  if (m) return { source_chat: `@${m[1]}`, source_message_id: Number(m[2]) };
  m = /^@?([A-Za-z0-9_]{3,})\|(\d+)$/.exec(trimmed);
  if (m) return { source_chat: `@${m[1]}`, source_message_id: Number(m[2]) };
  return null;
}

function isSignalTableMissing(err: unknown): boolean {
  const msg = (err instanceof Error ? err.message : String(err)).toLowerCase();
  return msg.includes('signal_members') && (
    msg.includes('does not exist') || msg.includes('pgrst205') || msg.includes('42p01') || msg.includes('could not find') || msg.includes('404')
  );
}

async function getSignalStats(): Promise<{ total: number; active: number; with_tg_id: number }> {
  if (hasLiveSupabase()) {
    const [tot, act, withTg] = await Promise.all([
      supabaseFetch('signal_members?select=id&limit=1', { headers: { Prefer: 'count=exact', Range: '0-0' } }),
      supabaseFetch('signal_members?select=id&is_active=eq.true&limit=1', { headers: { Prefer: 'count=exact', Range: '0-0' } }),
      supabaseFetch('signal_members?select=id&telegram_id=not.is.null&limit=1', { headers: { Prefer: 'count=exact', Range: '0-0' } }),
    ]);
    return { total: tot.total, active: act.total, with_tg_id: withTg.total };
  }
  return {
    total: signalMembers.length,
    active: signalMembers.filter((m) => m.is_active).length,
    with_tg_id: signalMembers.filter((m) => Boolean(m.telegram_id)).length,
  };
}

async function listSignalMembersData(
  search: string,
  status: string,
  sort: string
): Promise<SignalMember[]> {
  if (hasLiveSupabase()) {
    const allowedSorts = ['created_at.desc', 'created_at.asc', 'full_name.asc', 'telegram_id.desc'];
    const safeSort = allowedSorts.includes(sort) ? sort : 'created_at.desc';
    let q = `signal_members?select=id,phone_number,telegram_id,full_name,is_active,created_at,updated_at&order=${encodeURIComponent(safeSort)}&limit=1000`;
    if (status === 'active') q += '&is_active=eq.true';
    else if (status === 'paused') q += '&is_active=eq.false';
    const trimmed = search.trim();
    if (trimmed) {
      const sanitized = normalizeDigits(trimmed.replace(/[(),*"']/g, ''));
      if (sanitized) {
        const enc = encodeURIComponent(`*${sanitized}*`);
        const clauses = [`full_name.ilike.${enc}`, `phone_number.ilike.${enc}`];
        if (/^\d{3,20}$/.test(sanitized)) clauses.push(`telegram_id.eq.${sanitized}`);
        q += `&or=(${clauses.join(',')})`;
      }
    }
    const res = await supabaseFetch(q);
    return Array.isArray(res.data) ? (res.data as SignalMember[]).map((r) => ({
      ...r,
      telegram_id: r.telegram_id != null ? String(r.telegram_id) : null,
    })) : [];
  }

  let list = [...signalMembers];
  if (status === 'active') list = list.filter((m) => m.is_active);
  else if (status === 'paused') list = list.filter((m) => !m.is_active);
  const q = normalizeDigits(search.trim().toLowerCase());
  if (q) {
    list = list.filter((m) =>
      [m.full_name || '', m.phone_number || '', m.telegram_id || '']
        .join(' ')
        .toLowerCase()
        .includes(q)
    );
  }
  if (sort === 'created_at.asc') list.sort((a, b) => a.created_at.localeCompare(b.created_at));
  else if (sort === 'full_name.asc') list.sort((a, b) => (a.full_name || '').localeCompare(b.full_name || ''));
  else if (sort === 'telegram_id.desc') list.sort((a, b) => Number(b.telegram_id || 0) - Number(a.telegram_id || 0));
  else list.sort((a, b) => b.created_at.localeCompare(a.created_at));
  return list;
}

async function resolveTelegramIdsForPhones(phones: string[]): Promise<Map<string, string>> {
  const map = new Map<string, string>();
  const allCandidates: string[] = [];
  const candToNorm = new Map<string, string>();
  for (const raw of phones) {
    const norm = normalizePhone(raw);
    if (!norm) continue;
    for (const cand of buildPhoneLookupCandidates(norm)) {
      allCandidates.push(cand);
      candToNorm.set(cand, norm);
    }
  }
  const uniqueCands = Array.from(new Set(allCandidates));
  if (uniqueCands.length === 0) return map;

  if (hasLiveSupabase()) {
    for (let i = 0; i < uniqueCands.length; i += 80) {
      const chunk = uniqueCands.slice(i, i + 80);
      const inList = chunk.map((c) => `"${c.replace(/"/g, '')}"`).join(',');
      const res = await supabaseFetch(`users?select=telegram_id,phone_number&phone_number=in.(${encodeURIComponent(inList)})`);
      const rows = Array.isArray(res.data) ? (res.data as Array<{ telegram_id?: string | number; phone_number?: string }>) : [];
      for (const r of rows) {
        if (!r.telegram_id || !r.phone_number) continue;
        const pNorm = normalizePhone(r.phone_number);
        if (pNorm) map.set(pNorm, String(r.telegram_id));
        const origNorm = candToNorm.get(r.phone_number);
        if (origNorm) map.set(origNorm, String(r.telegram_id));
      }
    }
    return map;
  }

  for (const u of users) {
    const pNorm = normalizePhone(u.phone_number);
    if (pNorm) map.set(pNorm, u.telegram_id);
  }
  return map;
}

let botStatusCache: { ts: number; token: string; status: BotLiveStatus } | null = null;

async function fetchBotLiveStatus(
  supabaseOk: boolean,
  supabaseLatencyMs: number | null,
  forceRefresh = false
): Promise<BotLiveStatus> {
  const token = config.telegram_bot_token.trim();
  if (!token) {
    return {
      configured: false,
      online: false,
      botInfo: null,
      botError: null,
      latencyMs: null,
      webhookInfo: null,
      webhookError: null,
      supabaseOk,
      supabaseLatencyMs,
    };
  }

  if (
    !forceRefresh &&
    botStatusCache &&
    botStatusCache.token === token &&
    Date.now() - botStatusCache.ts < 30_000
  ) {
    return {
      ...botStatusCache.status,
      supabaseOk,
      supabaseLatencyMs,
    };
  }

  const t0 = Date.now();
  const [meRes, whRes] = await Promise.allSettled([
    callTelegramApi(token, 'getMe'),
    callTelegramApi(token, 'getWebhookInfo'),
  ]);
  const latencyMs = Date.now() - t0;

  const botInfo = meRes.status === 'fulfilled' ? (meRes.value as BotLiveStatus['botInfo']) : null;
  const botError = meRes.status === 'rejected'
    ? (meRes.reason instanceof Error ? meRes.reason.message : String(meRes.reason))
    : null;
  const webhookInfo = whRes.status === 'fulfilled' ? (whRes.value as BotLiveStatus['webhookInfo']) : null;
  const webhookError = whRes.status === 'rejected'
    ? (whRes.reason instanceof Error ? whRes.reason.message : String(whRes.reason))
    : null;

  const status: BotLiveStatus = {
    configured: true,
    online: botInfo !== null && botError === null,
    botInfo,
    botError,
    latencyMs,
    webhookInfo,
    webhookError,
    supabaseOk,
    supabaseLatencyMs,
  };
  botStatusCache = { ts: Date.now(), token, status };
  return status;
}

async function getUsersList(search: string, sort: string): Promise<BotUser[]> {
  if (hasLiveSupabase()) {
    const allowedSorts = ['verified_at.desc', 'verified_at.asc', 'created_at.desc', 'telegram_id.desc'];
    const safeSort = allowedSorts.includes(sort) ? sort : 'verified_at.desc';
    let q = `users?select=telegram_id,username,first_name,last_name,phone_number,verified_at,created_at&order=${encodeURIComponent(safeSort)}&limit=1000`;
    const trimmed = search.trim();
    if (trimmed) {
      const sanitized = trimmed.replace(/[(),*"']/g, '');
      if (sanitized) {
        const enc = encodeURIComponent(`*${sanitized}*`);
        const clauses = [
          `username.ilike.${enc}`,
          `first_name.ilike.${enc}`,
          `last_name.ilike.${enc}`,
          `phone_number.ilike.${enc}`,
        ];
        if (/^\d{3,20}$/.test(sanitized)) clauses.push(`telegram_id.eq.${sanitized}`);
        q += `&or=(${clauses.join(',')})`;
      }
    }
    const res = await supabaseFetch(q);
    return Array.isArray(res.data) ? (res.data as BotUser[]) : [];
  }

  let list = [...users];
  const q = search.trim().toLowerCase();
  if (q) {
    list = list.filter((u) =>
      [u.telegram_id, u.username, u.first_name, u.last_name, u.phone_number]
        .join(' ')
        .toLowerCase()
        .includes(q)
    );
  }
  if (sort === 'verified_at.asc') {
    list.sort((a, b) => a.verified_at.localeCompare(b.verified_at));
  } else if (sort === 'created_at.desc') {
    list.sort((a, b) => b.created_at.localeCompare(a.created_at));
  } else if (sort === 'telegram_id.desc') {
    list.sort((a, b) => Number(b.telegram_id) - Number(a.telegram_id));
  } else {
    list.sort((a, b) => b.verified_at.localeCompare(a.verified_at));
  }
  return list;
}

function getPanelTitle(lang: Lang): string {
  const raw = config.panel_title.trim();
  return !raw || raw === 'Timo Bot Admin' ? translate(lang, 'app.default_title') : raw;
}

function csvSafeCell(v: unknown): string {
  const s = String(v ?? '');
  return /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
}

function csvLine(cells: string[]): string {
  return cells.map((c) => `"${c.replace(/"/g, '""')}"`).join(',') + '\r\n';
}

// Ephemeral flash + auth cookie store
const flashes = new Map<string, { type: string; message: string }>();

function setFlash(res: Response, type: string, message: string): void {
  const id = crypto.randomBytes(8).toString('hex');
  flashes.set(id, { type, message });
  res.cookie('timo_flash', id, { httpOnly: true, sameSite: 'lax', path: '/' });
}

function consumeFlash(req: Request, res: Response): { type: string; message: string } | null {
  const cookies = parseCookies(req);
  const id = cookies.timo_flash;
  if (!id) return null;
  res.clearCookie('timo_flash', { path: '/' });
  const item = flashes.get(id) ?? null;
  flashes.delete(id);
  return item;
}

function getSessionAdmin(req: Request): PanelAdmin | null {
  const cookies = parseCookies(req);
  if (cookies.timo_signed_out === '1') return null;
  const adminId = Number(cookies.timo_admin_id || 1);
  return admins.find((a) => a.id === adminId && a.is_active) ?? null;
}

const app = express();
app.use(express.urlencoded({ extended: true }));
app.use(express.json());
app.use('/assets', express.static(path.join(process.cwd(), 'assets')));
app.use('/font', express.static(path.join(process.cwd(), 'font')));

app.get('/download-php-panel.zip', (_req: Request, res: Response) => {
  const zipBuf = buildPhpPanelZip(process.cwd());
  res.setHeader('Content-Type', 'application/zip');
  res.setHeader('Content-Disposition', 'attachment; filename="timo-panel-php.zip"');
  res.setHeader('Content-Length', String(zipBuf.length));
  res.send(zipBuf);
});

app.get(['/download-signal-members.sql', '/supabase/signal_members.sql'], (_req: Request, res: Response) => {
  const sqlPath = path.join(process.cwd(), 'supabase', 'signal_members.sql');
  if (!fs.existsSync(sqlPath)) {
    res.status(404).type('text/plain').send('signal_members.sql not found');
    return;
  }
  const sqlContent = fs.readFileSync(sqlPath);
  res.setHeader('Content-Type', 'application/sql; charset=UTF-8');
  res.setHeader('Content-Disposition', 'attachment; filename="signal_members.sql"');
  res.setHeader('Content-Length', String(sqlContent.length));
  res.send(sqlContent);
});

app.get('/install.php', (_req: Request, res: Response) => {
  return res.redirect('/login.php');
});

app.get('/login.php', (req: Request, res: Response) => {
  const lang = resolveLang(req, res);
  const theme = resolveTheme(req);
  if (getSessionAdmin(req)) {
    return res.redirect('/index.php');
  }
  const flash = consumeFlash(req, res);
  const panelTitle = getPanelTitle(lang);
  res.send(renderLoginHtml(req, lang, theme, panelTitle, flash, null, 'admin'));
});

app.post('/login.php', (req: Request, res: Response) => {
  const lang = resolveLang(req, res);
  const theme = resolveTheme(req);
  const username = String(req.body.username || '').trim();
  const password = String(req.body.password || '');
  const admin = admins.find((a) => a.username === username && a.is_active);
  if (!username || !password) {
    return res.send(renderLoginHtml(req, lang, theme, getPanelTitle(lang), null, translate(lang, 'login.err_empty'), username));
  }
  if (!admin || admin.password_hash !== hashPw(password)) {
    logAudit(username, 'login_failed', req.ip || '127.0.0.1');
    return res.send(renderLoginHtml(req, lang, theme, getPanelTitle(lang), null, translate(lang, 'login.err_invalid'), username));
  }
  admin.last_login_at = nowIso();
  logAudit(admin.username, 'login_success', '', null, req.ip || '127.0.0.1');
  res.clearCookie('timo_signed_out', { path: '/' });
  res.cookie('timo_admin_id', String(admin.id), { httpOnly: true, sameSite: 'lax', path: '/' });
  return res.redirect('/index.php');
});

app.post('/logout.php', (req: Request, res: Response) => {
  const lang = resolveLang(req, res);
  const admin = getSessionAdmin(req);
  if (admin) {
    logAudit(admin.username, 'logout', '', null, req.ip || '127.0.0.1');
  }
  res.cookie('timo_signed_out', '1', { httpOnly: true, sameSite: 'lax', path: '/' });
  setFlash(res, 'info', translate(lang, 'auth.signed_out'));
  return res.redirect('/login.php');
});

app.get(['/', '/index.php'], async (req: Request, res: Response) => {
  const lang = resolveLang(req, res);
  const theme = resolveTheme(req);
  const currentAdmin = getSessionAdmin(req);
  if (!currentAdmin) {
    setFlash(res, 'info', translate(lang, 'auth.require_login'));
    return res.redirect('/login.php');
  }

  const allowedTabs = ['overview', 'users', 'replies', 'broadcast', 'signal_members', 'signal_send', 'admins', 'settings', 'audit'] as const;
  const rawTab = typeof req.query.tab === 'string' ? req.query.tab : 'overview';
  const tab = (allowedTabs as readonly string[]).includes(rawTab) ? rawTab : 'overview';

  const search = typeof req.query.q === 'string' ? req.query.q.trim() : '';
  const signalStatusFilter = typeof req.query.status === 'string' && ['all', 'active', 'paused'].includes(req.query.status)
    ? req.query.status
    : 'all';
  const defaultSort = tab === 'signal_members' ? 'created_at.desc' : 'verified_at.desc';
  const sort = typeof req.query.sort === 'string' ? req.query.sort : defaultSort;
  const page = Math.max(1, Number(req.query.page || 1));

  const flash = consumeFlash(req, res);
  let dataError: string | null = null;
  let allUsers: BotUser[] = [];
  let replies = autoReplies;
  let signalList: SignalMember[] = [];
  let signalStats = { total: 0, active: 0, with_tg_id: 0 };
  let signalSetupMissing = false;
  let supabaseOk = true;
  let supabaseLatencyMs: number | null = null;

  const tSupa = Date.now();
  try {
    allUsers = await getUsersList(tab === 'users' ? search : '', tab === 'users' ? sort : 'verified_at.desc');
    if (hasLiveSupabase() && tab === 'replies') {
      const r = await supabaseFetch('auto_replies?select=*&order=updated_at.desc');
      if (Array.isArray(r.data)) replies = r.data as AutoReply[];
    }
    if (tab === 'signal_members' || tab === 'signal_send') {
      try {
        signalStats = await getSignalStats();
        if (tab === 'signal_members') {
          signalList = await listSignalMembersData(search, signalStatusFilter, sort);
        }
      } catch (sigErr) {
        if (isSignalTableMissing(sigErr)) {
          signalSetupMissing = true;
        } else {
          throw sigErr;
        }
      }
    }
    supabaseLatencyMs = Date.now() - tSupa;
  } catch (err) {
    dataError = err instanceof Error ? err.message : String(err);
    supabaseOk = false;
  }

  const forceRefresh = req.query.refresh === '1';
  const botStatus = tab === 'overview'
    ? await fetchBotLiveStatus(supabaseOk, supabaseLatencyMs, forceRefresh)
    : null;

  const html = renderAppHtml({
    req,
    lang,
    theme,
    tab,
    currentAdmin,
    allUsers,
    replies,
    signalMembersList: signalList,
    signalStats,
    signalStatusFilter,
    signalSetupMissing,
    signalReport: null,
    search,
    sort,
    page,
    flash,
    dataError,
    broadcastReport: null,
    botStatus,
  });
  res.send(html);
});

app.post(['/', '/index.php'], async (req: Request, res: Response) => {
  const lang = resolveLang(req, res);
  const theme = resolveTheme(req);
  const currentAdmin = getSessionAdmin(req);
  if (!currentAdmin) {
    return res.redirect('/login.php');
  }

  const allowedTabs = ['overview', 'users', 'replies', 'broadcast', 'signal_members', 'signal_send', 'admins', 'settings', 'audit'];
  const rawTab = typeof req.query.tab === 'string' ? req.query.tab : 'overview';
  const tab = allowedTabs.includes(rawTab) ? rawTab : 'overview';
  const action = String(req.body.action || '');
  const ip = req.ip || '127.0.0.1';
  const isSuperadmin = currentAdmin.role === 'superadmin';

  try {
    if (action === 'export_xlsx') {
      const exportQuery = String(req.body.q || '').trim();
      const rowsData = await getUsersList(exportQuery, 'verified_at.desc');
      const headers = [
        translate(lang, 'xlsx.col_row'),
        translate(lang, 'xlsx.col_tg_id'),
        translate(lang, 'xlsx.col_username'),
        translate(lang, 'xlsx.col_first_name'),
        translate(lang, 'xlsx.col_last_name'),
        translate(lang, 'xlsx.col_phone'),
        translate(lang, 'xlsx.col_verified_at'),
        translate(lang, 'xlsx.col_created_at'),
      ];
      const exportRows = rowsData.map((row, idx) => [
        idx + 1,
        String(row.telegram_id || ''),
        row.username ? `@${row.username}` : '',
        String(row.first_name || ''),
        String(row.last_name || ''),
        String(row.phone_number || ''),
        formatTs(row.verified_at, config.timezone),
        formatTs(row.created_at, config.timezone),
      ]);
      logAudit(currentAdmin.username, 'export_users_xlsx', 'public.users', { count: exportRows.length }, ip);
      const buffer = buildXlsxBuffer(
        translate(lang, 'xlsx.sheet_name'),
        headers,
        exportRows,
        lang === 'fa',
        [8, 18, 22, 20, 20, 20, 22, 22]
      );
      const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
      res.setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
      res.setHeader('Content-Disposition', `attachment; filename="timo-users-${stamp}.xlsx"`);
      return res.send(buffer);
    }

    if (action === 'export_csv') {
      const exportQuery = String(req.body.q || '').trim();
      const rowsData = await getUsersList(exportQuery, 'verified_at.desc');
      logAudit(currentAdmin.username, 'export_users_csv', 'public.users', { count: rowsData.length }, ip);
      const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
      let csv = '\uFEFF' + csvLine(['telegram_id', 'username', 'first_name', 'last_name', 'phone_number', 'verified_at', 'created_at']);
      for (const r of rowsData) {
        csv += csvLine([
          csvSafeCell(r.telegram_id),
          csvSafeCell(r.username),
          csvSafeCell(r.first_name),
          csvSafeCell(r.last_name),
          csvSafeCell(r.phone_number),
          csvSafeCell(r.verified_at),
          csvSafeCell(r.created_at),
        ]);
      }
      res.setHeader('Content-Type', 'text/csv; charset=UTF-8');
      res.setHeader('Content-Disposition', `attachment; filename="timo-users-${stamp}.csv"`);
      return res.send(csv);
    }

    if (action === 'delete_user') {
      const tgId = String(req.body.telegram_id || '').trim();
      if (!/^\d+$/.test(tgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      if (hasLiveSupabase()) {
        await supabaseFetch(`users?telegram_id=eq.${tgId}`, { method: 'DELETE' });
      } else {
        users = users.filter((u) => u.telegram_id !== tgId);
      }
      logAudit(currentAdmin.username, 'delete_user', tgId, null, ip);
      setFlash(res, 'success', translate(lang, 'msg.user_deleted', { id: tgId }));
      return res.redirect('/index.php?tab=users');
    }

    if (action === 'send_test_video') {
      const tgId = String(req.body.telegram_id || '').trim();
      if (!/^\d+$/.test(tgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      logAudit(currentAdmin.username, 'send_video_dm', tgId, { source: `${config.video_channel}#${config.video_message_id}` }, ip);
      setFlash(res, 'success', translate(lang, 'msg.video_sent', { id: tgId }));
      return res.redirect('/index.php?tab=users');
    }

    if (action === 'save_reply') {
      const keyword = String(req.body.keyword || '').trim();
      const matchType = req.body.match_type === 'contains' ? 'contains' : 'exact';
      const replyType = req.body.reply_type === 'channel_post' ? 'channel_post' : 'text';
      const replyText = String(req.body.reply_text || '').trim();
      const channelPostUrl = String(req.body.channel_post_url || '').trim();
      if (!keyword) throw new Error(translate(lang, 'msg.keyword_required'));

      let sourceChat: string | null = null;
      let sourceMessageId: number | null = null;
      if (replyType === 'channel_post') {
        const m = /^(?:https?:\/\/)?(?:t\.me|telegram\.me)\/([A-Za-z0-9_]{3,})\/(\d+)|^@([A-Za-z0-9_]{3,})\/(\d+)$/i.exec(channelPostUrl);
        if (!m) throw new Error(translate(lang, 'msg.invalid_post_link'));
        sourceChat = `@${m[1] || m[3]}`;
        sourceMessageId = Number(m[2] || m[4]);
      } else if (!replyText) {
        throw new Error(translate(lang, 'msg.reply_text_required'));
      }

      const existing = autoReplies.find((r) => r.keyword === keyword);
      if (existing) {
        existing.match_type = matchType;
        existing.reply_type = replyType;
        existing.reply_text = replyText || null;
        existing.source_chat = sourceChat;
        existing.source_message_id = sourceMessageId;
        existing.is_active = true;
      } else {
        autoReplies.unshift({
          id: nextReplyId++,
          keyword,
          match_type: matchType,
          reply_type: replyType,
          reply_text: replyText || null,
          source_chat: sourceChat,
          source_message_id: sourceMessageId,
          is_active: true,
        });
      }
      logAudit(currentAdmin.username, 'save_auto_reply', keyword, { reply_type: replyType, match_type: matchType }, ip);
      setFlash(res, 'success', translate(lang, 'msg.reply_saved'));
      return res.redirect('/index.php?tab=replies');
    }

    if (action === 'toggle_reply') {
      const ruleId = Number(req.body.rule_id || 0);
      const nextActive = String(req.body.next_active || '0') === '1';
      const rule = autoReplies.find((r) => r.id === ruleId);
      if (!rule) throw new Error(translate(lang, 'msg.invalid_rule_id'));
      rule.is_active = nextActive;
      logAudit(currentAdmin.username, 'toggle_auto_reply', String(ruleId), { is_active: nextActive }, ip);
      setFlash(res, 'success', translate(lang, 'msg.reply_toggled'));
      return res.redirect('/index.php?tab=replies');
    }

    if (action === 'delete_reply') {
      const ruleId = Number(req.body.rule_id || 0);
      if (ruleId <= 0) throw new Error(translate(lang, 'msg.invalid_rule_id'));
      autoReplies = autoReplies.filter((r) => r.id !== ruleId);
      logAudit(currentAdmin.username, 'delete_auto_reply', String(ruleId), null, ip);
      setFlash(res, 'success', translate(lang, 'msg.reply_deleted'));
      return res.redirect('/index.php?tab=replies');
    }

    if (action === 'broadcast_send') {
      if (!req.body.confirm_send) throw new Error(translate(lang, 'msg.confirm_send_required'));
      const mode = String(req.body.mode || 'single_text');
      const targetId = String(req.body.target_telegram_id || '').trim();
      const messageText = String(req.body.message_text || '').trim();
      const postLink = String(req.body.post_link || '').trim();
      const isCopy = mode.includes('copy');
      if (isCopy && !postLink) throw new Error(translate(lang, 'msg.invalid_post_link'));
      if (!isCopy && !messageText) throw new Error(translate(lang, 'msg.message_empty'));
      if (mode.startsWith('single') && !/^\d{3,20}$/.test(targetId)) {
        throw new Error(translate(lang, 'msg.invalid_test_tg_id'));
      }
      const attempted = mode.startsWith('single') ? 1 : Math.min(users.length, Number(req.body.batch_limit || 50));
      const report = { attempted, sent: attempted, failed: 0, sample_error: null };
      logAudit(currentAdmin.username, 'telegram_broadcast', mode, { attempted, sent: attempted, failed: 0 }, ip);
      return res.send(
        renderAppHtml({
          req,
          lang,
          theme,
          tab: 'broadcast',
          currentAdmin,
          allUsers: users,
          replies: autoReplies,
          signalMembersList: signalMembers,
          signalStats: {
            total: signalMembers.length,
            active: signalMembers.filter((m) => m.is_active).length,
            with_tg_id: signalMembers.filter((m) => Boolean(m.telegram_id)).length,
          },
          signalStatusFilter: 'all',
          signalSetupMissing: false,
          signalReport: null,
          search: '',
          sort: 'verified_at.desc',
          page: 1,
          flash: null,
          dataError: null,
          broadcastReport: report,
          botStatus: null,
        })
      );
    }

    if (action === 'export_signal_xlsx') {
      const rowsData = await listSignalMembersData('', 'all', 'created_at.desc');
      const headers = [
        translate(lang, 'xlsx.col_row'),
        translate(lang, 'signal_members.col_name'),
        translate(lang, 'signal_members.col_phone'),
        translate(lang, 'signal_members.col_tg_id'),
        translate(lang, 'signal_members.col_status'),
        translate(lang, 'signal_members.col_created'),
      ];
      const exportRows = rowsData.map((row, idx) => [
        idx + 1,
        String(row.full_name || ''),
        String(row.phone_number || ''),
        row.telegram_id ? String(row.telegram_id) : '',
        translate(lang, row.is_active ? 'common.active' : 'common.paused'),
        formatTs(row.created_at, config.timezone),
      ]);
      logAudit(currentAdmin.username, 'export_signal_xlsx', 'public.signal_members', { count: exportRows.length }, ip);
      const buffer = buildXlsxBuffer(
        translate(lang, 'signal_members.xlsx_sheet'),
        headers,
        exportRows,
        lang === 'fa',
        [8, 24, 20, 18, 14, 22]
      );
      const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
      res.setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
      res.setHeader('Content-Disposition', `attachment; filename="timo-signal-members-${stamp}.xlsx"`);
      return res.send(buffer);
    }

    if (action === 'export_signal_csv') {
      const rowsData = await listSignalMembersData('', 'all', 'created_at.desc');
      logAudit(currentAdmin.username, 'export_signal_csv', 'public.signal_members', { count: rowsData.length }, ip);
      const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
      let csv = '\uFEFF' + csvLine(['id', 'full_name', 'phone_number', 'telegram_id', 'is_active', 'created_at']);
      for (const r of rowsData) {
        csv += csvLine([
          csvSafeCell(r.id),
          csvSafeCell(r.full_name || ''),
          csvSafeCell(r.phone_number || ''),
          csvSafeCell(r.telegram_id || ''),
          r.is_active ? 'true' : 'false',
          csvSafeCell(r.created_at),
        ]);
      }
      res.setHeader('Content-Type', 'text/csv; charset=UTF-8');
      res.setHeader('Content-Disposition', `attachment; filename="timo-signal-members-${stamp}.csv"`);
      return res.send(csv);
    }

    if (action === 'add_signal_member') {
      const fullName = String(req.body.full_name || '').trim();
      const phoneRaw = String(req.body.phone_number || '').trim();
      const tgIdRaw = normalizeDigits(String(req.body.telegram_id || '').trim());

      let normalizedPhone: string | null = null;
      if (phoneRaw) {
        normalizedPhone = normalizePhone(phoneRaw);
        if (!normalizedPhone) throw new Error(translate(lang, 'msg.signal_invalid_phone'));
      }
      let tgId: string | null = null;
      if (tgIdRaw) {
        if (!/^\d{4,20}$/.test(tgIdRaw)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
        tgId = tgIdRaw;
      }
      if (!normalizedPhone && !tgId) {
        throw new Error(translate(lang, 'msg.signal_identifier_required'));
      }

      if (hasLiveSupabase()) {
        await supabaseFetch('signal_members', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Prefer: 'return=minimal' },
          body: JSON.stringify({
            full_name: fullName || null,
            phone_number: normalizedPhone,
            telegram_id: tgId ? Number(tgId) : null,
            is_active: true,
            updated_at: nowIso(),
          }),
        });
      } else {
        signalMembers.unshift({
          id: nextSignalMemberId++,
          full_name: fullName || null,
          phone_number: normalizedPhone,
          telegram_id: tgId,
          is_active: true,
          created_at: nowIso(),
          updated_at: nowIso(),
        });
      }
      logAudit(currentAdmin.username, 'add_signal_member', normalizedPhone || tgId || '', { full_name: fullName }, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_member_added'));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'import_signal_members') {
      const bulkRaw = String(req.body.bulk_lines || '').trim();
      if (!bulkRaw) throw new Error(translate(lang, 'msg.signal_import_empty'));
      const parsed = parseSignalBulkLines(bulkRaw);
      if (parsed.length === 0) throw new Error(translate(lang, 'msg.signal_import_empty'));

      const existing = await listSignalMembersData('', 'all', 'created_at.desc');
      const seenPhones = new Set(existing.map((m) => normalizePhone(m.phone_number)).filter((x): x is string => Boolean(x)));
      const seenTgIds = new Set(existing.map((m) => m.telegram_id).filter((x): x is string => Boolean(x)));

      let inserted = 0;
      let skipped = 0;
      const toInsert: Array<{ full_name: string | null; phone_number: string | null; telegram_id: number | null; is_active: boolean; updated_at: string }> = [];

      for (const item of parsed) {
        if ((item.phone_number && seenPhones.has(item.phone_number)) || (item.telegram_id && seenTgIds.has(item.telegram_id))) {
          skipped++;
          continue;
        }
        if (item.phone_number) seenPhones.add(item.phone_number);
        if (item.telegram_id) seenTgIds.add(item.telegram_id);
        if (hasLiveSupabase()) {
          toInsert.push({
            full_name: item.full_name,
            phone_number: item.phone_number,
            telegram_id: item.telegram_id ? Number(item.telegram_id) : null,
            is_active: true,
            updated_at: nowIso(),
          });
        } else {
          signalMembers.unshift({
            id: nextSignalMemberId++,
            full_name: item.full_name,
            phone_number: item.phone_number,
            telegram_id: item.telegram_id,
            is_active: true,
            created_at: nowIso(),
            updated_at: nowIso(),
          });
        }
        inserted++;
      }

      if (hasLiveSupabase() && toInsert.length > 0) {
        for (let i = 0; i < toInsert.length; i += 200) {
          await supabaseFetch('signal_members', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Prefer: 'return=minimal' },
            body: JSON.stringify(toInsert.slice(i, i + 200)),
          });
        }
      }

      logAudit(currentAdmin.username, 'import_signal_members', 'public.signal_members', { inserted, skipped }, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_import_done', { inserted, skipped }));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'update_signal_member') {
      const memberId = Number(req.body.member_id || 0);
      if (memberId <= 0) throw new Error(translate(lang, 'msg.invalid_rule_id'));
      const fullName = String(req.body.full_name || '').trim();
      const phoneRaw = String(req.body.phone_number || '').trim();
      const tgIdRaw = normalizeDigits(String(req.body.telegram_id || '').trim());
      const isActive = String(req.body.is_active || '1') === '1';

      let normalizedPhone: string | null = null;
      if (phoneRaw) {
        normalizedPhone = normalizePhone(phoneRaw);
        if (!normalizedPhone) throw new Error(translate(lang, 'msg.signal_invalid_phone'));
      }
      let tgId: string | null = null;
      if (tgIdRaw) {
        if (!/^\d{4,20}$/.test(tgIdRaw)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
        tgId = tgIdRaw;
      }
      if (!normalizedPhone && !tgId) {
        throw new Error(translate(lang, 'msg.signal_identifier_required'));
      }

      if (hasLiveSupabase()) {
        await supabaseFetch(`signal_members?id=eq.${memberId}`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Prefer: 'return=minimal' },
          body: JSON.stringify({
            full_name: fullName || null,
            phone_number: normalizedPhone,
            telegram_id: tgId ? Number(tgId) : null,
            is_active: isActive,
            updated_at: nowIso(),
          }),
        });
      } else {
        const target = signalMembers.find((m) => m.id === memberId);
        if (!target) throw new Error(translate(lang, 'msg.invalid_rule_id'));
        target.full_name = fullName || null;
        target.phone_number = normalizedPhone;
        target.telegram_id = tgId;
        target.is_active = isActive;
        target.updated_at = nowIso();
      }
      logAudit(currentAdmin.username, 'update_signal_member', String(memberId), { is_active: isActive }, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_member_updated'));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'toggle_signal_member') {
      const memberId = Number(req.body.member_id || 0);
      const nextActive = String(req.body.next_active || '0') === '1';
      if (memberId <= 0) throw new Error(translate(lang, 'msg.invalid_rule_id'));
      if (hasLiveSupabase()) {
        await supabaseFetch(`signal_members?id=eq.${memberId}`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', Prefer: 'return=minimal' },
          body: JSON.stringify({ is_active: nextActive, updated_at: nowIso() }),
        });
      } else {
        const target = signalMembers.find((m) => m.id === memberId);
        if (!target) throw new Error(translate(lang, 'msg.invalid_rule_id'));
        target.is_active = nextActive;
        target.updated_at = nowIso();
      }
      logAudit(currentAdmin.username, 'toggle_signal_member', String(memberId), { is_active: nextActive }, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_member_toggled'));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'delete_signal_member') {
      const memberId = Number(req.body.member_id || 0);
      if (memberId <= 0) throw new Error(translate(lang, 'msg.invalid_rule_id'));
      if (hasLiveSupabase()) {
        await supabaseFetch(`signal_members?id=eq.${memberId}`, { method: 'DELETE' });
      } else {
        signalMembers = signalMembers.filter((m) => m.id !== memberId);
      }
      logAudit(currentAdmin.username, 'delete_signal_member', String(memberId), null, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_member_deleted'));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'sync_signal_member_ids') {
      const allMembers = await listSignalMembersData('', 'all', 'created_at.desc');
      const missing = allMembers.filter((m) => !m.telegram_id && m.phone_number);
      const phoneMap = await resolveTelegramIdsForPhones(missing.map((m) => m.phone_number || ''));
      let resolvedCount = 0;
      for (const m of missing) {
        const norm = normalizePhone(m.phone_number);
        const foundTg = norm ? phoneMap.get(norm) : undefined;
        if (foundTg) {
          if (hasLiveSupabase()) {
            await supabaseFetch(`signal_members?id=eq.${m.id}`, {
              method: 'PATCH',
              headers: { 'Content-Type': 'application/json', Prefer: 'return=minimal' },
              body: JSON.stringify({ telegram_id: Number(foundTg), updated_at: nowIso() }),
            });
          } else {
            m.telegram_id = foundTg;
            m.updated_at = nowIso();
          }
          resolvedCount++;
        }
      }
      logAudit(currentAdmin.username, 'sync_signal_member_ids', 'public.signal_members', { checked: missing.length, resolved: resolvedCount }, ip);
      setFlash(res, 'success', translate(lang, 'msg.signal_sync_done', { checked: missing.length, resolved: resolvedCount }));
      return res.redirect('/index.php?tab=signal_members');
    }

    if (action === 'send_signal') {
      if (!req.body.confirm_send) throw new Error(translate(lang, 'msg.confirm_send_required'));
      const modeRaw = String(req.body.mode || 'text');
      const mode = ['text', 'photo', 'copy'].includes(modeRaw) ? modeRaw : 'text';
      const target = String(req.body.target || 'all_active') === 'test' ? 'test' : 'all_active';
      const testTgId = normalizeDigits(String(req.body.test_telegram_id || '').trim());
      const photoUrlRaw = String(req.body.photo_url || '').trim();
      const postLink = String(req.body.post_link || '').trim();
      const messageText = String(req.body.message_text || '').trim();

      let parsedPost: { source_chat: string; source_message_id: number } | null = null;
      let safePhotoUrl: string | null = null;
      if (mode === 'copy') {
        parsedPost = parseChannelPostLink(postLink);
        if (!parsedPost) throw new Error(translate(lang, 'msg.invalid_post_link'));
      } else if (mode === 'photo') {
        safePhotoUrl = safeExternalUrl(photoUrlRaw);
        if (!safePhotoUrl) throw new Error(translate(lang, 'msg.signal_photo_url_invalid'));
      } else if (!messageText) {
        throw new Error(translate(lang, 'msg.message_empty'));
      }

      const recipients: string[] = [];
      let activeCount = 0;
      let unresolvedCount = 0;
      let signalSetupMissing = false;
      let currentStats = { total: 0, active: 0, with_tg_id: 0 };

      try {
        currentStats = await getSignalStats();
      } catch (err) {
        if (isSignalTableMissing(err)) signalSetupMissing = true;
      }

      if (target === 'test') {
        if (!/^\d{4,20}$/.test(testTgId)) throw new Error(translate(lang, 'msg.invalid_test_tg_id'));
        recipients.push(testTgId);
        activeCount = 1;
      } else {
        const activeList = await listSignalMembersData('', 'active', 'created_at.desc');
        activeCount = activeList.length;
        const missingPhones = activeList.filter((m) => !m.telegram_id && m.phone_number).map((m) => m.phone_number || '');
        const resolvedMap = await resolveTelegramIdsForPhones(missingPhones);
        const seen = new Set<string>();
        for (const m of activeList) {
          let tgId = m.telegram_id;
          if (!tgId && m.phone_number) {
            const pNorm = normalizePhone(m.phone_number);
            if (pNorm) tgId = resolvedMap.get(pNorm) || null;
          }
          if (tgId) {
            if (!seen.has(tgId)) {
              seen.add(tgId);
              recipients.push(tgId);
            }
          } else {
            unresolvedCount++;
          }
        }
        if (recipients.length === 0) throw new Error(translate(lang, 'msg.signal_no_active_members'));
      }

      let sent = 0;
      let failed = 0;
      let sampleError: string | null = null;
      const botToken = config.telegram_bot_token.trim();

      if (botToken) {
        for (const chatId of recipients) {
          try {
            if (mode === 'copy' && parsedPost) {
              await callTelegramApi(botToken, 'copyMessage', {
                chat_id: Number(chatId),
                from_chat_id: parsedPost.source_chat,
                message_id: parsedPost.source_message_id,
                ...(messageText ? { caption: messageText } : {}),
              });
            } else if (mode === 'photo' && safePhotoUrl) {
              await callTelegramApi(botToken, 'sendPhoto', {
                chat_id: Number(chatId),
                photo: safePhotoUrl,
                ...(messageText ? { caption: messageText, parse_mode: 'HTML' } : {}),
              });
            } else {
              await callTelegramApi(botToken, 'sendMessage', {
                chat_id: Number(chatId),
                text: messageText,
                parse_mode: 'HTML',
              });
            }
            sent++;
          } catch (sendErr) {
            failed++;
            sampleError = sendErr instanceof Error ? sendErr.message : String(sendErr);
          }
        }
      } else {
        sent = recipients.length;
      }

      const signalReport: SignalReport = {
        active: activeCount,
        targeted: recipients.length,
        sent,
        failed,
        unresolved: unresolvedCount,
        sample_error: sampleError,
      };
      logAudit(currentAdmin.username, 'send_signal', `${target}:${mode}`, {
        active: activeCount,
        targeted: recipients.length,
        sent,
        failed,
        unresolved: unresolvedCount,
      }, ip);

      return res.send(
        renderAppHtml({
          req,
          lang,
          theme,
          tab: 'signal_send',
          currentAdmin,
          allUsers: users,
          replies: autoReplies,
          signalMembersList: signalMembers,
          signalStats: currentStats,
          signalStatusFilter: 'all',
          signalSetupMissing,
          signalReport,
          search: '',
          sort: 'created_at.desc',
          page: 1,
          flash: null,
          dataError: null,
          broadcastReport: null,
          botStatus: null,
        })
      );
    }

    if (action === 'change_password') {
      const curPw = String(req.body.current_password || '');
      const newPw = String(req.body.new_password || '');
      const confirmPw = String(req.body.confirm_password || '');
      if (currentAdmin.password_hash !== hashPw(curPw)) throw new Error(translate(lang, 'msg.current_pw_wrong'));
      if (newPw.length < 10) throw new Error(translate(lang, 'msg.pw_min_length'));
      if (newPw !== confirmPw) throw new Error(translate(lang, 'msg.pw_mismatch'));
      currentAdmin.password_hash = hashPw(newPw);
      logAudit(currentAdmin.username, 'change_password', currentAdmin.username, null, ip);
      setFlash(res, 'success', translate(lang, 'msg.pw_updated'));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'add_bot_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_bot_admins'));
      const tgId = String(req.body.telegram_id || '').trim();
      if (!/^\d{4,20}$/.test(tgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      const label = String(req.body.label || '').trim();
      const note = String(req.body.note || '').trim();
      const entries = getBotAdminsList();
      if (entries.some((item) => item.telegram_id === tgId)) {
        throw new Error(translate(lang, 'msg.bot_admin_exists'));
      }
      entries.push({ telegram_id: tgId, label, note, added_at: nowIso() });
      saveBotAdminsList(entries);
      logAudit(currentAdmin.username, 'add_bot_admin', tgId, { label }, ip);
      setFlash(res, 'success', translate(lang, 'msg.bot_admin_added', { id: tgId }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'update_bot_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_bot_admins'));
      const origId = String(req.body.original_telegram_id || '').trim();
      const nextId = String(req.body.telegram_id || '').trim();
      if (!/^\d{4,20}$/.test(origId) || !/^\d{4,20}$/.test(nextId)) {
        throw new Error(translate(lang, 'msg.invalid_tg_id'));
      }
      const label = String(req.body.label || '').trim();
      const note = String(req.body.note || '').trim();
      const entries = getBotAdminsList();
      if (nextId !== origId && entries.some((item) => item.telegram_id === nextId)) {
        throw new Error(translate(lang, 'msg.bot_admin_exists'));
      }
      const target = entries.find((item) => item.telegram_id === origId);
      if (!target) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      target.telegram_id = nextId;
      target.label = label;
      target.note = note;
      saveBotAdminsList(entries);
      logAudit(currentAdmin.username, 'update_bot_admin', nextId, { from: origId, label }, ip);
      setFlash(res, 'success', translate(lang, 'msg.bot_admin_updated', { id: nextId }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'remove_bot_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_bot_admins'));
      const tgId = String(req.body.telegram_id || '').trim();
      if (!/^\d{4,20}$/.test(tgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      saveBotAdminsList(getBotAdminsList().filter((item) => item.telegram_id !== tgId));
      logAudit(currentAdmin.username, 'remove_bot_admin', tgId, null, ip);
      setFlash(res, 'success', translate(lang, 'msg.bot_admin_removed', { id: tgId }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'create_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_add'));
      const newUsername = String(req.body.username || '').trim();
      const newDisplay = String(req.body.display_name || '').trim() || newUsername;
      const newRole = req.body.role === 'superadmin' ? 'superadmin' : 'admin';
      const newPassword = String(req.body.password || '');
      const newTgId = String(req.body.telegram_id || '').trim();
      const syncToBot = String(req.body.sync_to_bot || '') === '1';

      if (!/^[a-zA-Z0-9_.-]{3,40}$/.test(newUsername)) throw new Error(translate(lang, 'msg.username_invalid'));
      if (newTgId && !/^\d{4,20}$/.test(newTgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      if (newPassword.length < 10) throw new Error(translate(lang, 'msg.pw_min_length'));
      if (admins.some((a) => a.username === newUsername)) throw new Error(translate(lang, 'msg.username_exists'));

      const created: PanelAdmin = {
        id: nextAdminId++,
        username: newUsername,
        display_name: newDisplay,
        telegram_id: newTgId || null,
        password_hash: hashPw(newPassword),
        role: newRole,
        is_active: true,
        last_login_at: '',
      };
      admins.push(created);

      if (syncToBot && newTgId) {
        const botEntries = getBotAdminsList();
        if (!botEntries.some((b) => b.telegram_id === newTgId)) {
          botEntries.push({
            telegram_id: newTgId,
            label: newDisplay,
            note: translate(lang, newRole === 'superadmin' ? 'role.superadmin' : 'role.admin'),
            added_at: nowIso(),
          });
          saveBotAdminsList(botEntries);
        }
      }

      logAudit(
        currentAdmin.username,
        'create_admin',
        newUsername,
        { role: newRole, created_id: created.id, tg_id: newTgId || null, sync_to_bot: syncToBot },
        ip
      );
      setFlash(res, 'success', translate(lang, 'msg.admin_created', { username: newUsername }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'update_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_toggle'));
      const targetId = Number(req.body.target_admin_id || 0);
      const target = admins.find((a) => a.id === targetId);
      if (!target) throw new Error(translate(lang, 'msg.invalid_target_admin'));

      const editDisplay = String(req.body.display_name || '').trim() || target.username;
      const editRole = req.body.role === 'superadmin' ? 'superadmin' : 'admin';
      const editTgId = String(req.body.telegram_id || '').trim();
      const editNewPw = String(req.body.new_password || '');

      if (editTgId && !/^\d{4,20}$/.test(editTgId)) throw new Error(translate(lang, 'msg.invalid_tg_id'));
      if (editNewPw && editNewPw.length < 10) throw new Error(translate(lang, 'msg.pw_min_length'));
      if (target.role === 'superadmin' && target.is_active && editRole !== 'superadmin' && countActiveSuperadmins() <= 1) {
        throw new Error(translate(lang, 'msg.cannot_demote_last_superadmin'));
      }

      target.display_name = editDisplay;
      target.role = editRole;
      target.telegram_id = editTgId || null;
      if (editNewPw) {
        target.password_hash = hashPw(editNewPw);
      }
      logAudit(
        currentAdmin.username,
        'update_admin',
        target.username,
        { role: editRole, tg_id: editTgId || null, pw_changed: Boolean(editNewPw) },
        ip
      );
      setFlash(res, 'success', translate(lang, 'msg.admin_updated', { username: target.username }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'toggle_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_toggle'));
      const targetId = Number(req.body.target_admin_id || 0);
      const nextActive = String(req.body.next_active || '0') === '1';
      const target = admins.find((a) => a.id === targetId && a.id !== currentAdmin.id);
      if (!target) throw new Error(translate(lang, 'msg.invalid_target_admin'));
      if (target.role === 'superadmin' && target.is_active && !nextActive && countActiveSuperadmins() <= 1) {
        throw new Error(translate(lang, 'msg.cannot_demote_last_superadmin'));
      }
      target.is_active = nextActive;
      logAudit(currentAdmin.username, 'toggle_admin', target.username, { is_active: nextActive }, ip);
      setFlash(res, 'success', translate(lang, 'msg.admin_status_updated'));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'delete_admin') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_toggle'));
      const targetId = Number(req.body.target_admin_id || 0);
      if (targetId <= 0) throw new Error(translate(lang, 'msg.invalid_target_admin'));
      if (targetId === currentAdmin.id) throw new Error(translate(lang, 'msg.cannot_delete_self'));
      const target = admins.find((a) => a.id === targetId);
      if (!target) throw new Error(translate(lang, 'msg.invalid_target_admin'));
      if (target.role === 'superadmin' && target.is_active && countActiveSuperadmins() <= 1) {
        throw new Error(translate(lang, 'msg.cannot_demote_last_superadmin'));
      }
      admins = admins.filter((a) => a.id !== targetId);
      logAudit(currentAdmin.username, 'delete_admin', target.username, { deleted_id: targetId }, ip);
      setFlash(res, 'success', translate(lang, 'msg.admin_deleted', { username: target.username }));
      return res.redirect('/index.php?tab=admins');
    }

    if (action === 'save_settings') {
      if (!isSuperadmin) throw new Error(translate(lang, 'msg.superadmin_only_settings'));
      config.panel_title = String(req.body.panel_title || '').trim() || translate(lang, 'app.default_title');
      config.timezone = String(req.body.timezone || 'Asia/Tehran').trim() || 'Asia/Tehran';
      config.video_channel = String(req.body.video_channel || '@timovid').trim() || '@timovid';
      config.video_message_id = Math.max(1, Number(req.body.video_message_id || 2));
      const resultsLink = String(req.body.results_channel_link || '').trim();
      if (resultsLink && !safeExternalUrl(resultsLink)) throw new Error(translate(lang, 'msg.invalid_results_link'));
      config.results_channel_link = resultsLink;
      config.admin_telegram_ids = String(req.body.admin_telegram_ids || '').trim();
      const supaUrl = String(req.body.supabase_url || '').trim().replace(/\/+$/, '');
      if (supaUrl) {
        if (!/^https:\/\/[a-zA-Z0-9.-]+/.test(supaUrl)) throw new Error(translate(lang, 'msg.invalid_supabase_url'));
        config.supabase_url = supaUrl;
      }
      const newSupaKey = String(req.body.new_supabase_key || '').trim();
      if (newSupaKey) config.supabase_service_key = newSupaKey;
      const newBotToken = String(req.body.new_bot_token || '').trim();
      if (newBotToken) {
        config.telegram_bot_token = newBotToken;
        botStatusCache = null;
      }
      logAudit(currentAdmin.username, 'save_settings', 'config.php', { keys_rotated: Boolean(newSupaKey || newBotToken) }, ip);
      setFlash(res, 'success', translate(lang, 'msg.settings_saved'));
      return res.redirect('/index.php?tab=settings');
    }

    return res.redirect(`/index.php?tab=${encodeURIComponent(tab)}`);
  } catch (err) {
    setFlash(res, 'error', err instanceof Error ? err.message : String(err));
    return res.redirect(`/index.php?tab=${encodeURIComponent(tab)}`);
  }
});

function renderLoginHtml(
  req: Request,
  lang: Lang,
  theme: 'light' | 'dark',
  panelTitle: string,
  flash: { type: string; message: string } | null,
  error: string | null,
  usernameValue: string
): string {
  const dir = lang === 'fa' ? 'rtl' : 'ltr';
  const showPw = e(translate(lang, 'common.show_pw'));
  const hidePw = e(translate(lang, 'common.hide_pw'));
  return `<!doctype html>
<html lang="${e(lang)}" dir="${dir}" data-theme="${theme}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>${e(translate(lang, 'login.page_title'))} — ${e(panelTitle)}</title>
  ${themeHeadScript}
  ${lang === 'fa' ? '<link rel="preload" href="/font/Webfonts/fonts/woff2/YekanBakh-Regular.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/font/Webfonts/fonts/woff2/YekanBakh-Bold.woff2" as="font" type="font/woff2" crossorigin>' : ''}
  <link rel="stylesheet" href="/assets/style.css?v=1.5.0">
</head>
<body>
  <main class="auth-shell">
    <section class="auth-card">
      <div class="auth-toolbar">
        ${renderLangSwitcher(req, lang)}
        ${renderThemeToggle(lang)}
      </div>
      <div class="brand-row">
        <div class="brand-badge">T</div>
        <div>
          <h1 class="brand-title">${e(panelTitle)}</h1>
          <p class="brand-sub">${e(translate(lang, 'login.subtitle'))}</p>
        </div>
      </div>
      ${flash ? `<div class="alert alert-${flash.type === 'success' ? 'success' : flash.type === 'error' ? 'error' : 'info'}">${e(flash.message)}</div>` : ''}
      ${error ? `<div class="alert alert-error">${e(error)}</div>` : ''}
      <form method="post" action="/login.php">
        <div class="form-group">
          <label class="form-label" for="username">${e(translate(lang, 'login.username'))}</label>
          <input class="input mono" dir="ltr" id="username" name="username" type="text" required autocomplete="username" value="${e(usernameValue)}">
        </div>
        <div class="form-group">
          <label class="form-label" for="password">${e(translate(lang, 'login.password'))}</label>
          <div class="pw-field">
            <input class="input" dir="ltr" id="password" name="password" type="password" required autocomplete="current-password" value="admin123456">
            <button class="pw-toggle-btn" type="button" data-pw-toggle="password" aria-label="${showPw}" data-label-show="${showPw}" data-label-hide="${hidePw}">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <button class="btn btn-primary btn-block" type="submit">${e(translate(lang, 'login.submit'))}</button>
      </form>
    </section>
  </main>
  <script src="/assets/app.js?v=1.5.0"></script>
</body>
</html>`;
}

function renderAppHtml(ctx: {
  req: Request;
  lang: Lang;
  theme: 'light' | 'dark';
  tab: string;
  currentAdmin: PanelAdmin;
  allUsers: BotUser[];
  replies: AutoReply[];
  signalMembersList: SignalMember[];
  signalStats: { total: number; active: number; with_tg_id: number };
  signalStatusFilter: string;
  signalSetupMissing: boolean;
  signalReport: SignalReport | null;
  search: string;
  sort: string;
  page: number;
  flash: { type: string; message: string } | null;
  dataError: string | null;
  broadcastReport: { attempted: number; sent: number; failed: number; sample_error: string | null } | null;
  botStatus: BotLiveStatus | null;
}): string {
  const {
    req, lang, theme, tab, currentAdmin, allUsers, replies,
    signalMembersList, signalStats, signalStatusFilter, signalSetupMissing, signalReport,
    search, sort, page, flash, dataError, broadcastReport, botStatus,
  } = ctx;
  const dir = lang === 'fa' ? 'rtl' : 'ltr';
  const panelTitle = getPanelTitle(lang);
  const t = (key: string, params: Record<string, string | number> = {}) => translate(lang, key, params);

  const navIcons: Record<string, string> = {
    overview: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
    users: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    replies: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
    broadcast: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>',
    signals: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4.9 19.1C1 15.2 1 8.8 4.9 4.9"/><path d="M7.8 16.2c-2.3-2.3-2.3-6.1 0-8.5"/><circle cx="12" cy="12" r="2"/><path d="M16.2 7.8c2.3 2.3 2.3 6.1 0 8.5"/><path d="M19.1 4.9C23 8.8 23 15.2 19.1 19.1"/></svg>',
    admins: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>',
    settings: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
    audit: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>',
  };

  const workspaceNav: Array<[string, string]> = [
    ['overview', t('nav.overview')],
    ['users', t('nav.users')],
    ['replies', t('nav.replies')],
    ['broadcast', t('nav.broadcast')],
  ];
  const signalSubNav: Array<[string, string]> = [
    ['signal_members', t('nav.signal_members')],
    ['signal_send', t('nav.signal_send')],
  ];
  const isSignalTab = tab === 'signal_members' || tab === 'signal_send';
  const systemNav: Array<[string, string]> = [
    ['admins', t('nav.admins')],
    ['settings', t('nav.settings')],
    ['audit', t('nav.audit')],
  ];
  const navItems: Array<[string, string]> = [
    ...workspaceNav,
    ['signal_members', `${t('nav.signals')} / ${t('nav.signal_members')}`],
    ['signal_send', `${t('nav.signals')} / ${t('nav.signal_send')}`],
    ...systemNav,
  ];
  const currentPageLabel = navItems.find(([slug]) => slug === tab)?.[1] ?? t('nav.overview');
  const roleLabel = t(currentAdmin.role === 'superadmin' ? 'role.superadmin' : 'role.admin');
  const adminDisplay = currentAdmin.display_name || currentAdmin.username;
  const adminInitial = Array.from(adminDisplay.trim())[0]?.toUpperCase() || 'A';

  const nowMs = Date.now();
  const last24h = allUsers.filter((u) => nowMs - new Date(u.verified_at).getTime() <= 86400_000).length;
  const last7d = allUsers.filter((u) => nowMs - new Date(u.verified_at).getTime() <= 7 * 86400_000).length;
  const activeReplies = replies.filter((r) => r.is_active).length;

  const botAdminsList = getBotAdminsList();
  const eyeIcon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
  const copyIcon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
  const showPwLbl = t('common.show_pw');
  const hidePwLbl = t('common.hide_pw');
  const copyLbl = t('common.copy');
  const copiedLbl = t('common.copied');

  const dayFmt = new Intl.DateTimeFormat('en-CA', {
    timeZone: config.timezone || 'Asia/Tehran',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  });
  const dailyMap = new Map<string, number>();
  for (let i = 6; i >= 0; i--) {
    const key = dayFmt.format(new Date(nowMs - i * 86400_000));
    dailyMap.set(key, 0);
  }
  for (const u of allUsers) {
    const d = new Date(u.verified_at);
    if (!Number.isNaN(d.getTime())) {
      const k = dayFmt.format(d);
      if (dailyMap.has(k)) {
        dailyMap.set(k, (dailyMap.get(k) || 0) + 1);
      }
    }
  }
  const dailyEntries = Array.from(dailyMap.entries());
  const maxDayCount = Math.max(1, ...dailyEntries.map(([, v]) => v));

  let bodyHtml = '';
  if (tab === 'overview') {
    const resultsHref = safeExternalUrl(config.results_channel_link);
    const bs = botStatus ?? {
      configured: false,
      online: false,
      botInfo: null,
      botError: null,
      latencyMs: null,
      webhookInfo: null,
      webhookError: null,
      supabaseOk: true,
      supabaseLatencyMs: null,
    };
    const statusVariant = !bs.configured ? 'warn' : bs.online ? 'ok' : 'error';
    const statusHeadline = !bs.configured
      ? t('overview.bot_status_unconfigured')
      : bs.online
        ? t('overview.bot_status_online')
        : t('overview.bot_status_error');
    const botUsername = bs.botInfo?.username ? String(bs.botInfo.username) : '';
    const botName = bs.botInfo?.first_name ? String(bs.botInfo.first_name) : (!bs.configured ? t('common.not_set') : t('common.unavailable'));
    const botId = bs.botInfo?.id ? String(bs.botInfo.id) : t('common.dash');
    const webhookUrl = bs.webhookInfo?.url ? String(bs.webhookInfo.url).trim() : '';
    const isWebhook = webhookUrl !== '';
    const pendingUpdates = bs.webhookInfo && typeof bs.webhookInfo.pending_update_count === 'number'
      ? bs.webhookInfo.pending_update_count
      : null;
    const lastErrMsg = bs.webhookInfo?.last_error_message ? String(bs.webhookInfo.last_error_message).trim() : '';
    const lastErrDate = bs.webhookInfo?.last_error_date
      ? formatTs(new Date(bs.webhookInfo.last_error_date * 1000).toISOString(), config.timezone)
      : '';
    const hasBanner = Boolean(bs.botError || lastErrMsg || (!bs.configured) || (bs.webhookError && !bs.botError));

    bodyHtml = `
      <section class="bot-status-card" aria-label="${e(t('overview.bot_status_title'))}">
        <div class="bot-status-header">
          <div class="bot-status-lead">
            <div class="bot-status-icon is-${statusVariant}" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="11" width="18" height="10" rx="2"/>
                <circle cx="12" cy="5" r="2"/>
                <path d="M12 7v4"/>
                <line x1="8" y1="16" x2="8" y2="16"/>
                <line x1="16" y1="16" x2="16" y2="16"/>
              </svg>
            </div>
            <div>
              <div class="bot-status-headline">
                <h2 class="card-title">${e(t('overview.bot_status_title'))}</h2>
                <span class="status-inline status-inline--${statusVariant}">
                  <span class="status-dot status-dot--${statusVariant}"></span>
                  <span>${e(statusHeadline)}</span>
                </span>
              </div>
              <p class="card-sub">${e(t('overview.bot_config_sub'))}</p>
            </div>
          </div>

          <div class="actions-row">
            <a class="btn btn-sm" href="/index.php?tab=overview&refresh=1">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
              <span>${e(t('overview.bot_refresh'))}</span>
            </a>
            ${!bs.configured ? `<a class="btn btn-primary btn-sm" href="/index.php?tab=settings">${e(t('overview.bot_configure'))}</a>` : ''}
            ${botUsername ? `<a class="btn btn-primary btn-sm" href="https://t.me/${e(botUsername)}" target="_blank" rel="noopener noreferrer">${e(t('overview.open_bot', { username: botUsername }))}</a>` : ''}
            ${resultsHref ? `<a class="btn btn-sm" href="${e(resultsHref)}" target="_blank" rel="noopener noreferrer">${e(t('overview.results_channel'))}</a>` : ''}
          </div>
        </div>

        ${!bs.configured ? `<div class="alert alert-info bot-error-banner">${e(t('overview.bot_status_unconfigured_hint'))}</div>` : ''}
        ${bs.botError ? `<div class="alert alert-error bot-error-banner">${e(t('overview.bot_api_failed', { error: bs.botError }))}</div>` : ''}
        ${lastErrMsg ? `<div class="alert alert-warn bot-error-banner"><strong>${e(t('overview.bot_last_error'))}:</strong> <span class="mono" dir="ltr">${e(lastErrMsg)}</span>${lastErrDate ? ` <span class="help-text">· ${e(t('overview.bot_last_error_at', { time: lastErrDate }))}</span>` : ''}</div>` : (bs.webhookError && !bs.botError ? `<div class="alert alert-warn bot-error-banner">${e(bs.webhookError)}</div>` : '')}

        <div class="bot-diag-grid" style="margin-top: ${hasBanner ? '14px' : '0'};">
          <div class="bot-diag-cell">
            <div class="bot-diag-label">${e(t('overview.bot_identity'))}</div>
            <div class="bot-diag-value" dir="auto">${e(botName)}</div>
            <div class="bot-diag-sub mono" dir="ltr">${botUsername ? `@${e(botUsername)} · ID ${e(botId)}` : e(t('common.unavailable'))}</div>
          </div>

          <div class="bot-diag-cell">
            <div class="bot-diag-label">${e(t('overview.bot_delivery_mode'))}</div>
            <div class="bot-diag-value">${e(bs.webhookInfo ? (isWebhook ? t('overview.mode_webhook') : t('overview.mode_polling')) : t('common.unavailable'))}</div>
            <div class="bot-diag-sub mono" dir="ltr">${e(bs.webhookInfo ? (isWebhook ? webhookUrl : 'getUpdates()') : '—')}</div>
          </div>

          <div class="bot-diag-cell">
            <div class="bot-diag-label">${e(t('overview.bot_pending_updates'))}</div>
            <div class="bot-diag-value mono ${pendingUpdates !== null && pendingUpdates > 0 ? 'status-inline--warn' : ''}" dir="ltr">${pendingUpdates !== null ? e(pendingUpdates.toLocaleString()) : e(t('common.dash'))}</div>
            <div class="bot-diag-sub">${e(pendingUpdates !== null && pendingUpdates > 0 ? t('overview.bot_pending_hint_warn') : t('overview.bot_pending_hint_ok'))}</div>
          </div>

          <div class="bot-diag-cell">
            <div class="bot-diag-label">${e(t('overview.bot_latency'))}</div>
            <div class="bot-diag-value mono" dir="ltr">${bs.latencyMs !== null ? `${bs.latencyMs} ms` : e(t('common.dash'))}</div>
            <div class="bot-diag-sub">
              ${e(t('overview.bot_database_status'))}:
              <strong class="${bs.supabaseOk ? 'status-inline--ok' : 'status-inline--error'}">${e(bs.supabaseOk ? t('overview.db_connected') : t('overview.db_error'))}</strong>
              ${bs.supabaseLatencyMs !== null ? `<span class="mono" dir="ltr">(${bs.supabaseLatencyMs} ms)</span>` : ''}
            </div>
          </div>
        </div>

        <div class="bot-status-meta-row">
          <div class="bot-meta-group">
            <div class="bot-meta-item">
              <span class="bot-meta-label">${e(t('overview.video_channel_msg'))}:</span>
              <span class="mono" dir="ltr">${e(config.video_channel)} #${config.video_message_id}</span>
            </div>
            <div class="bot-meta-item">
              <span class="bot-meta-label">${e(t('overview.admin_tg_ids'))}:</span>
              <span class="mono" dir="ltr">${e(config.admin_telegram_ids || t('common.not_set'))}</span>
            </div>
            <div class="bot-meta-item">
              <span class="bot-meta-label">${e(t('overview.mount_path'))}:</span>
              <span class="mono" dir="ltr">/</span>
            </div>
          </div>
          <div class="actions-row">
            <a class="btn btn-sm" href="/index.php?tab=admins">${e(t('overview.bot_admins_manage', { count: botAdminsList.length }))}</a>
            <a class="btn btn-sm" href="/index.php?tab=users">${e(t('overview.quick_users'))}</a>
            <a class="btn btn-sm" href="/index.php?tab=replies">${e(t('overview.quick_replies'))}</a>
            <a class="btn btn-sm" href="/index.php?tab=broadcast">${e(t('overview.quick_broadcast'))}</a>
          </div>
        </div>
      </section>

      <div class="kpi-grid">
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('overview.total_users'))}</div>
            <span class="kpi-icon" aria-hidden="true">${navIcons.users}</span>
          </div>
          <div class="kpi-value mono">${e(allUsers.length.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('overview.total_users_hint'))}</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('overview.last_24h'))}</div>
            <span class="kpi-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></span>
          </div>
          <div class="kpi-value mono">${e(last24h.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('overview.last_24h_hint'))}</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('overview.last_7d'))}</div>
            <span class="kpi-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></span>
          </div>
          <div class="kpi-value mono">${e(last7d.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('overview.last_7d_hint'))}</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('overview.active_replies'))}</div>
            <span class="kpi-icon" aria-hidden="true">${navIcons.replies}</span>
          </div>
          <div class="kpi-value mono" dir="ltr">${activeReplies} / ${replies.length}</div>
          <div class="kpi-hint">${e(t('overview.active_replies_hint'))}</div>
        </div>
      </div>

      <section class="card card-pad" aria-label="${e(t('overview.trend_7d_title'))}">
        <div class="trend-header">
          <div>
            <h2 class="card-title">${e(t('overview.trend_7d_title'))}</h2>
            <p class="card-sub">${e(t('overview.trend_7d_sub'))}</p>
          </div>
          <div class="trend-total mono" dir="ltr">${e(last7d.toLocaleString())}</div>
        </div>
        <div class="trend-chart">
          ${dailyEntries.map(([dayKey, cnt]) => {
            const pct = cnt > 0 ? Math.max(10, Math.round((cnt / maxDayCount) * 100)) : 4;
            const shortDate = dayKey.slice(5);
            return `<div class="trend-bar-col">
              <div class="trend-bar-value mono">${e(cnt.toLocaleString())}</div>
              <div class="trend-bar-track">
                <div class="trend-bar-fill ${cnt === 0 ? 'is-zero' : ''}" style="height: ${pct}%;"></div>
              </div>
              <div class="trend-bar-label mono" dir="ltr">${e(shortDate)}</div>
            </div>`;
          }).join('')}
        </div>
      </section>

      <div class="two-col">
        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${e(t('overview.recent_users'))}</h2>
              <p class="card-sub">${e(t('overview.recent_users_sub'))}</p>
            </div>
            <a class="btn btn-sm" href="/index.php?tab=users">${e(t('overview.view_all'))}</a>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>${e(t('overview.col_tg_id'))}</th>
                  <th>${e(t('overview.col_name'))}</th>
                  <th>${e(t('overview.col_phone'))}</th>
                  <th>${e(t('overview.col_verified'))}</th>
                </tr>
              </thead>
              <tbody>
                ${allUsers.slice(0, 8).map((u) => {
                  const fullName = `${u.first_name} ${u.last_name}`.trim();
                  return `<tr>
                    <td class="mono" dir="ltr">${e(u.telegram_id)}</td>
                    <td dir="auto"><div class="cell-primary">${e(fullName || t('common.dash'))}</div>${u.username ? `<div class="cell-sub mono" dir="ltr">@${e(u.username)}</div>` : ''}</td>
                    <td class="mono" dir="ltr">${e(u.phone_number)}</td>
                    <td class="mono" dir="ltr">${e(formatTs(u.verified_at, config.timezone))}</td>
                  </tr>`;
                }).join('') || `<tr><td colspan="4" class="empty-cell">${e(t('overview.no_recent_users'))}</td></tr>`}
              </tbody>
            </table>
          </div>
        </section>

        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${e(t('overview.recent_audit'))}</h2>
              <p class="card-sub">${e(t('overview.recent_audit_sub'))}</p>
            </div>
            <a class="btn btn-sm" href="/index.php?tab=audit">${e(t('overview.full_log'))}</a>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>${e(t('overview.col_admin'))}</th>
                  <th>${e(t('overview.col_action'))}</th>
                  <th>${e(t('overview.col_target'))}</th>
                  <th>${e(t('overview.col_time'))}</th>
                </tr>
              </thead>
              <tbody>
                ${auditLogs.slice(0, 8).map((log) => `<tr>
                  <td class="mono" dir="ltr">${e(log.admin_username)}</td>
                  <td><span class="code-key">${e(log.action)}</span></td>
                  <td class="mono" dir="auto">${e(log.target || t('common.dash'))}</td>
                  <td class="mono" dir="ltr">${e(formatTs(log.created_at, config.timezone))}</td>
                </tr>`).join('') || `<tr><td colspan="4" class="empty-cell">${e(t('overview.no_recent_audit'))}</td></tr>`}
              </tbody>
            </table>
          </div>
        </section>
      </div>`;
  } else if (tab === 'users') {
    const perPage = 25;
    const total = allUsers.length;
    const totalPages = Math.max(1, Math.ceil(total / perPage));
    const safePage = Math.min(page, totalPages);
    const slice = allUsers.slice((safePage - 1) * perPage, safePage * perPage);
    bodyHtml = `
      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">${e(t('users.title', { count: total.toLocaleString() }))}</h2>
            <p class="card-sub">${e(t('users.subtitle'))}</p>
          </div>
          <div class="actions-row">
            <form class="inline-form" method="post" action="/index.php?tab=users">
              <input type="hidden" name="action" value="export_xlsx">
              <input type="hidden" name="q" value="${e(search)}">
              <button class="btn btn-primary btn-sm" type="submit">${e(t('btn.export_excel'))}</button>
            </form>
            <form class="inline-form" method="post" action="/index.php?tab=users">
              <input type="hidden" name="action" value="export_csv">
              <input type="hidden" name="q" value="${e(search)}">
              <button class="btn btn-sm" type="submit">${e(t('btn.export_csv'))}</button>
            </form>
          </div>
        </div>
        <div class="toolbar">
          <form class="search-form" method="get" action="/index.php">
            <input type="hidden" name="tab" value="users">
            <input class="input" id="timo-users-search" style="max-width: 300px;" type="search" name="q" value="${e(search)}" placeholder="${e(t('users.search_placeholder'))}" dir="auto">
            <select class="select" style="max-width: 200px;" name="sort">
              <option value="verified_at.desc"${sort === 'verified_at.desc' ? ' selected' : ''}>${e(t('users.sort_verified_desc'))}</option>
              <option value="verified_at.asc"${sort === 'verified_at.asc' ? ' selected' : ''}>${e(t('users.sort_verified_asc'))}</option>
              <option value="created_at.desc"${sort === 'created_at.desc' ? ' selected' : ''}>${e(t('users.sort_created_desc'))}</option>
              <option value="telegram_id.desc"${sort === 'telegram_id.desc' ? ' selected' : ''}>${e(t('users.sort_tg_id_desc'))}</option>
            </select>
            <button class="btn btn-primary btn-sm" type="submit">${e(t('users.btn_search'))}</button>
            ${search ? `<a class="btn btn-sm" href="/index.php?tab=users">${e(t('users.btn_reset'))}</a>` : ''}
          </form>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${e(t('users.col_tg_id'))}</th>
                <th>${e(t('users.col_name'))}</th>
                <th>${e(t('users.col_username'))}</th>
                <th>${e(t('users.col_phone'))}</th>
                <th>${e(t('users.col_verified_at'))}</th>
                <th>${e(t('users.col_actions'))}</th>
              </tr>
            </thead>
            <tbody>
              ${slice.map((u) => {
                const fullName = `${u.first_name} ${u.last_name}`.trim();
                return `<tr>
                  <td class="mono" dir="ltr">${e(u.telegram_id)}</td>
                  <td dir="auto">${e(fullName || t('common.dash'))}</td>
                  <td class="mono" dir="ltr">${u.username ? `@${e(u.username)}` : e(t('common.dash'))}</td>
                  <td class="mono" dir="ltr">${e(u.phone_number)}</td>
                  <td class="mono" dir="ltr">${e(formatTs(u.verified_at, config.timezone))}</td>
                  <td>
                    <div class="actions-row">
                      <form class="inline-form" method="post" action="/index.php?tab=users">
                        <input type="hidden" name="action" value="send_test_video">
                        <input type="hidden" name="telegram_id" value="${e(u.telegram_id)}">
                        <button class="btn btn-sm" type="submit">${e(t('users.btn_send_video'))}</button>
                      </form>
                      <form class="inline-form" method="post" action="/index.php?tab=users" data-confirm="${e(t('msg.confirm_delete', { id: u.telegram_id }))}">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="telegram_id" value="${e(u.telegram_id)}">
                        <button class="btn btn-danger btn-sm" type="submit">${e(t('users.btn_delete'))}</button>
                      </form>
                    </div>
                  </td>
                </tr>`;
              }).join('') || `<tr><td colspan="6" class="kpi-label">${e(t('users.empty'))}</td></tr>`}
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <span>${e(t('users.pagination_summary', { page: safePage, total_pages: totalPages, total: total.toLocaleString() }))}</span>
          <div class="actions-row">
            ${safePage > 1 ? `<a class="btn btn-sm" href="/index.php?tab=users&q=${encodeURIComponent(search)}&sort=${encodeURIComponent(sort)}&page=${safePage - 1}">${e(t('users.btn_prev'))}</a>` : ''}
            ${safePage < totalPages ? `<a class="btn btn-sm" href="/index.php?tab=users&q=${encodeURIComponent(search)}&sort=${encodeURIComponent(sort)}&page=${safePage + 1}">${e(t('users.btn_next'))}</a>` : ''}
          </div>
        </div>
      </section>`;
  } else if (tab === 'replies') {
    bodyHtml = `
      <div class="two-col">
        <section class="card card-pad">
          <h2 class="card-title">${e(t('replies.form_title'))}</h2>
          <p class="card-sub" style="margin-bottom: 16px;">${e(t('replies.form_sub'))}</p>
          <form method="post" action="/index.php?tab=replies">
            <input type="hidden" name="action" value="save_reply">
            <div class="form-group">
              <label class="form-label" for="keyword">${e(t('replies.keyword_label'))}</label>
              <input class="input" id="keyword" name="keyword" type="text" required dir="auto" placeholder="${e(t('replies.keyword_placeholder'))}">
            </div>
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="match_type">${e(t('replies.match_type_label'))}</label>
                <select class="select" id="match_type" name="match_type">
                  <option value="exact">${e(t('replies.match_exact'))}</option>
                  <option value="contains">${e(t('replies.match_contains'))}</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label" for="reply_type_select">${e(t('replies.reply_type_label'))}</label>
                <select class="select" id="reply_type_select" name="reply_type">
                  <option value="text">${e(t('replies.type_text'))}</option>
                  <option value="channel_post">${e(t('replies.type_channel_post'))}</option>
                </select>
              </div>
            </div>
            <div class="form-group" id="channel_post_group" style="display: none;">
              <label class="form-label" for="channel_post_url">${e(t('replies.post_url_label'))}</label>
              <input class="input mono" dir="ltr" id="channel_post_url" name="channel_post_url" type="text" placeholder="https://t.me/timovid/2">
              <span class="help-text">${e(t('replies.post_url_help'))}</span>
            </div>
            <div class="form-group">
              <label class="form-label" for="reply_text">${e(t('replies.reply_text_label'))}</label>
              <textarea class="textarea" id="reply_text" name="reply_text" dir="auto" placeholder="${e(t('replies.reply_text_placeholder'))}"></textarea>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('replies.btn_save'))}</button>
          </form>
        </section>
        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${e(t('replies.list_title', { count: replies.length }))}</h2>
              <p class="card-sub">${e(t('replies.list_sub'))}</p>
            </div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>${e(t('replies.col_keyword'))}</th>
                  <th>${e(t('replies.col_response'))}</th>
                  <th>${e(t('replies.col_status'))}</th>
                  <th>${e(t('replies.col_actions'))}</th>
                </tr>
              </thead>
              <tbody>
                ${replies.map((r) => `<tr>
                  <td>
                    <div class="cell-primary" dir="auto">${e(r.keyword)}</div>
                    <div class="cell-sub">${e(r.match_type === 'contains' ? t('replies.match_contains') : t('replies.match_exact'))}</div>
                  </td>
                  <td dir="auto">
                    ${r.reply_type === 'channel_post' && r.source_chat ? `<div class="code-key" dir="ltr">${e(r.source_chat)} #${e(r.source_message_id)}</div>` : ''}
                    ${r.reply_text ? `<div style="margin-top: 2px; max-width: 260px; word-break: break-word;">${e(r.reply_text)}</div>` : ''}
                  </td>
                  <td>
                    <span class="status-inline ${r.is_active ? 'status-inline--ok' : 'status-inline--warn'}">
                      <span class="status-dot ${r.is_active ? 'status-dot--ok' : 'status-dot--warn'}"></span>
                      <span>${e(r.is_active ? t('common.active') : t('common.paused'))}</span>
                    </span>
                  </td>
                  <td>
                    <div class="actions-row">
                      <form class="inline-form" method="post" action="/index.php?tab=replies">
                        <input type="hidden" name="action" value="toggle_reply">
                        <input type="hidden" name="rule_id" value="${r.id}">
                        <input type="hidden" name="next_active" value="${r.is_active ? '0' : '1'}">
                        <button class="btn btn-sm" type="submit">${e(r.is_active ? t('replies.btn_pause') : t('replies.btn_enable'))}</button>
                      </form>
                      <form class="inline-form" method="post" action="/index.php?tab=replies" data-confirm="${e(t('replies.confirm_delete', { keyword: r.keyword }))}">
                        <input type="hidden" name="action" value="delete_reply">
                        <input type="hidden" name="rule_id" value="${r.id}">
                        <button class="btn btn-danger btn-sm" type="submit">${e(t('replies.btn_delete'))}</button>
                      </form>
                    </div>
                  </td>
                </tr>`).join('') || `<tr><td colspan="4" class="empty-cell">${e(t('replies.empty'))}</td></tr>`}
              </tbody>
            </table>
          </div>
        </section>
      </div>`;
  } else if (tab === 'broadcast') {
    const defaultPost = `${config.video_channel}/${config.video_message_id}`;
    bodyHtml = `
      ${broadcastReport ? `<div class="alert ${broadcastReport.failed > 0 ? 'alert-warn' : 'alert-success'}">
        <strong>${e(t('broadcast.finished'))}</strong>
        ${e(t('broadcast.attempted', { count: broadcastReport.attempted }))} —
        ${e(t('broadcast.delivered'))} <strong>${broadcastReport.sent}</strong>،
        ${e(t('broadcast.failed'))} <strong>${broadcastReport.failed}</strong>.
      </div>` : ''}
      <section class="card card-pad" style="max-width: 780px;">
        <h2 class="card-title">${e(t('broadcast.title'))}</h2>
        <p class="card-sub" style="margin-bottom: 18px;">${e(t('broadcast.sub', { count: allUsers.length.toLocaleString() }))}</p>
        <form method="post" action="/index.php?tab=broadcast">
          <input type="hidden" name="action" value="broadcast_send">
          <div class="form-group">
            <label class="form-label" for="broadcast_mode_select">${e(t('broadcast.mode_label'))}</label>
            <select class="select" id="broadcast_mode_select" name="mode">
              <option value="single_text">${e(t('broadcast.mode_single_text'))}</option>
              <option value="single_copy">${e(t('broadcast.mode_single_copy'))}</option>
              <option value="batch_text">${e(t('broadcast.mode_batch_text'))}</option>
              <option value="batch_copy">${e(t('broadcast.mode_batch_copy'))}</option>
            </select>
          </div>
          <div class="form-group" id="broadcast_target_group">
            <label class="form-label" for="target_telegram_id">${e(t('broadcast.target_id_label'))}</label>
            <input class="input mono" dir="ltr" id="target_telegram_id" name="target_telegram_id" type="text" placeholder="6249628261">
          </div>
          <div class="form-group" id="broadcast_post_group" style="display: none;">
            <label class="form-label" for="post_link">${e(t('broadcast.post_link_label'))}</label>
            <input class="input mono" dir="ltr" id="post_link" name="post_link" type="text" value="${e(defaultPost)}">
          </div>
          <div class="form-group" id="broadcast_text_group">
            <label class="form-label" for="message_text">${e(t('broadcast.message_label'))}</label>
            <textarea class="textarea" id="message_text" name="message_text" dir="auto" placeholder="${e(t('broadcast.message_placeholder'))}"></textarea>
          </div>
          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="batch_offset">${e(t('broadcast.batch_offset'))}</label>
              <input class="input mono" dir="ltr" id="batch_offset" name="batch_offset" type="number" min="0" value="0">
            </div>
            <div class="form-group">
              <label class="form-label" for="batch_limit">${e(t('broadcast.batch_limit'))}</label>
              <input class="input mono" dir="ltr" id="batch_limit" name="batch_limit" type="number" min="1" max="100" value="50">
            </div>
          </div>
          <div class="form-group">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer;">
              <input type="checkbox" name="confirm_send" value="1" required>
              <span>${e(t('broadcast.confirm_check'))}</span>
            </label>
          </div>
          <button class="btn btn-primary" type="submit">${e(t('broadcast.btn_send'))}</button>
        </form>
      </section>`;
  } else if (tab === 'signal_members') {
    const perPage = 25;
    const totalFiltered = signalMembersList.length;
    const totalPages = Math.max(1, Math.ceil(totalFiltered / perPage));
    const safePage = Math.min(page, totalPages);
    const slice = signalMembersList.slice((safePage - 1) * perPage, safePage * perPage);
    bodyHtml = `
      ${signalSetupMissing ? `<div class="alert alert-warn">${e(t('signal_members.setup_missing'))}</div>` : ''}
      <section class="kpi-grid kpi-grid-3" aria-label="${e(t('signal_members.page_title'))}">
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('signal_members.stat_total'))}</div>
            <span class="kpi-icon" aria-hidden="true">${navIcons.users}</span>
          </div>
          <div class="kpi-value mono">${e(signalStats.total.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('signal_members.list_sub'))}</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('signal_members.stat_active'))}</div>
            <span class="kpi-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span>
          </div>
          <div class="kpi-value mono">${e(signalStats.active.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('signal_members.filter_active'))}</div>
        </div>
        <div class="kpi-card">
          <div class="kpi-top">
            <div class="kpi-label">${e(t('signal_members.stat_reachable'))}</div>
            <span class="kpi-icon" aria-hidden="true">${navIcons.broadcast}</span>
          </div>
          <div class="kpi-value mono">${e(signalStats.with_tg_id.toLocaleString())}</div>
          <div class="kpi-hint">${e(t('signal_members.btn_sync_ids'))}</div>
        </div>
      </section>

      <div class="two-col">
        <section class="card card-pad">
          <h2 class="card-title">${e(t('signal_members.add_title'))}</h2>
          <p class="card-sub" style="margin-bottom: 16px;">${e(t('signal_members.add_sub'))}</p>
          <form method="post" action="/index.php?tab=signal_members" autocomplete="off">
            <input type="hidden" name="action" value="add_signal_member">
            <div class="form-group">
              <label class="form-label" for="sig_full_name">${e(t('signal_members.full_name'))}</label>
              <input class="input" id="sig_full_name" name="full_name" type="text" maxlength="120" placeholder="${e(t('signal_members.full_name_placeholder'))}" dir="auto">
            </div>
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="sig_phone">${e(t('signal_members.phone'))}</label>
                <input class="input mono" dir="ltr" id="sig_phone" name="phone_number" type="text" placeholder="${e(t('signal_members.phone_placeholder'))}">
              </div>
              <div class="form-group">
                <label class="form-label" for="sig_tg_id">${e(t('signal_members.tg_id'))}</label>
                <input class="input mono" dir="ltr" id="sig_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" placeholder="${e(t('signal_members.tg_id_placeholder'))}">
              </div>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('signal_members.btn_add'))}</button>
          </form>
        </section>

        <section class="card card-pad">
          <h2 class="card-title">${e(t('signal_members.bulk_title'))}</h2>
          <p class="card-sub" style="margin-bottom: 16px;">${e(t('signal_members.bulk_sub'))}</p>
          <form method="post" action="/index.php?tab=signal_members">
            <input type="hidden" name="action" value="import_signal_members">
            <div class="form-group">
              <textarea class="textarea mono" dir="auto" id="sig_bulk_lines" name="bulk_lines" rows="5" required placeholder="${e(t('signal_members.bulk_placeholder'))}"></textarea>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('signal_members.btn_import'))}</button>
          </form>
        </section>
      </div>

      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">${e(t('signal_members.list_title', { count: totalFiltered.toLocaleString() }))}</h2>
            <p class="card-sub">${e(t('signal_members.list_sub'))}</p>
          </div>
          <div class="actions-row">
            <form class="inline-form" method="post" action="/index.php?tab=signal_members">
              <input type="hidden" name="action" value="sync_signal_member_ids">
              <button class="btn btn-sm" type="submit">${e(t('signal_members.btn_sync_ids'))}</button>
            </form>
            <a class="btn btn-primary btn-sm" href="/index.php?tab=signal_send">${e(t('signal_members.btn_go_send'))}</a>
            <form class="inline-form" method="post" action="/index.php?tab=signal_members">
              <input type="hidden" name="action" value="export_signal_xlsx">
              <button class="btn btn-sm" type="submit">${e(t('btn.export_excel'))}</button>
            </form>
            <form class="inline-form" method="post" action="/index.php?tab=signal_members">
              <input type="hidden" name="action" value="export_signal_csv">
              <button class="btn btn-sm" type="submit">${e(t('btn.export_csv'))}</button>
            </form>
          </div>
        </div>
        <div class="toolbar">
          <form class="search-form" method="get" action="/index.php">
            <input type="hidden" name="tab" value="signal_members">
            <input class="input" id="timo-signal-search" style="max-width: 280px;" type="search" name="q" value="${e(search)}" placeholder="${e(t('signal_members.search_placeholder'))}" dir="auto">
            <select class="select" style="max-width: 170px;" name="status">
              <option value="all"${signalStatusFilter === 'all' ? ' selected' : ''}>${e(t('signal_members.filter_all'))}</option>
              <option value="active"${signalStatusFilter === 'active' ? ' selected' : ''}>${e(t('signal_members.filter_active'))}</option>
              <option value="paused"${signalStatusFilter === 'paused' ? ' selected' : ''}>${e(t('signal_members.filter_paused'))}</option>
            </select>
            <select class="select" style="max-width: 185px;" name="sort">
              <option value="created_at.desc"${sort === 'created_at.desc' ? ' selected' : ''}>${e(t('signal_members.sort_newest'))}</option>
              <option value="created_at.asc"${sort === 'created_at.asc' ? ' selected' : ''}>${e(t('signal_members.sort_oldest'))}</option>
              <option value="full_name.asc"${sort === 'full_name.asc' ? ' selected' : ''}>${e(t('signal_members.sort_name'))}</option>
              <option value="telegram_id.desc"${sort === 'telegram_id.desc' ? ' selected' : ''}>${e(t('signal_members.sort_tg_id'))}</option>
            </select>
            <button class="btn btn-primary btn-sm" type="submit">${e(t('users.btn_search'))}</button>
            ${search || signalStatusFilter !== 'all' ? `<a class="btn btn-sm" href="/index.php?tab=signal_members">${e(t('users.btn_reset'))}</a>` : ''}
          </form>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${e(t('signal_members.col_name'))}</th>
                <th>${e(t('signal_members.col_phone'))}</th>
                <th>${e(t('signal_members.col_tg_id'))}</th>
                <th>${e(t('signal_members.col_status'))}</th>
                <th>${e(t('signal_members.col_created'))}</th>
                <th>${e(t('signal_members.col_actions'))}</th>
              </tr>
            </thead>
            <tbody>
              ${slice.map((m) => {
                const editRowId = `edit-signal-member-${m.id}`;
                return `<tr>
                  <td dir="auto"><div class="cell-primary">${e(m.full_name || t('common.dash'))}</div></td>
                  <td>
                    ${m.phone_number ? `<div class="id-copy-cell">
                      <span class="mono" dir="ltr">${e(m.phone_number)}</span>
                      <button class="btn btn-xs btn-copy" type="button" data-copy="${e(m.phone_number)}" data-label-default="${e(copyLbl)}" data-label-copied="${e(copiedLbl)}">${copyIcon}<span class="copy-text">${e(copyLbl)}</span></button>
                    </div>` : `<span class="cell-sub">${e(t('common.dash'))}</span>`}
                  </td>
                  <td>
                    ${m.telegram_id ? `<div class="id-copy-cell">
                      <span class="mono" dir="ltr">${e(m.telegram_id)}</span>
                      <button class="btn btn-xs btn-copy" type="button" data-copy="${e(m.telegram_id)}" data-label-default="${e(copyLbl)}" data-label-copied="${e(copiedLbl)}">${copyIcon}<span class="copy-text">${e(copyLbl)}</span></button>
                    </div>` : `<span class="cell-sub">${e(t('signal_members.tg_pending'))}</span>`}
                  </td>
                  <td>
                    <span class="status-inline ${m.is_active ? 'status-inline--ok' : 'status-inline--warn'}">
                      <span class="status-dot ${m.is_active ? 'status-dot--ok' : 'status-dot--warn'}"></span>
                      <span>${e(t(m.is_active ? 'common.active' : 'common.paused'))}</span>
                    </span>
                  </td>
                  <td class="mono" dir="ltr">${e(formatTs(m.created_at, config.timezone))}</td>
                  <td>
                    <div class="actions-row">
                      <button class="btn btn-sm" type="button" data-toggle-target="${e(editRowId)}" aria-expanded="false">${e(t('common.edit'))}</button>
                      <form class="inline-form" method="post" action="/index.php?tab=signal_members">
                        <input type="hidden" name="action" value="toggle_signal_member">
                        <input type="hidden" name="member_id" value="${m.id}">
                        <input type="hidden" name="next_active" value="${m.is_active ? '0' : '1'}">
                        <button class="btn btn-sm" type="submit">${e(t(m.is_active ? 'signal_members.btn_pause' : 'signal_members.btn_enable'))}</button>
                      </form>
                      <form class="inline-form" method="post" action="/index.php?tab=signal_members" data-confirm="${e(t('signal_members.confirm_delete'))}">
                        <input type="hidden" name="action" value="delete_signal_member">
                        <input type="hidden" name="member_id" value="${m.id}">
                        <button class="btn btn-danger btn-sm" type="submit">${e(t('common.delete'))}</button>
                      </form>
                    </div>
                  </td>
                </tr>
                <tr class="inline-edit-row" id="${e(editRowId)}" hidden>
                  <td colspan="6">
                    <form class="inline-edit-panel" method="post" action="/index.php?tab=signal_members" autocomplete="off">
                      <input type="hidden" name="action" value="update_signal_member">
                      <input type="hidden" name="member_id" value="${m.id}">
                      <div class="inline-edit-heading">${e(t('signal_members.edit_heading'))}</div>
                      <div class="form-grid">
                        <div class="form-group">
                          <label class="form-label" for="edit_sig_name_${m.id}">${e(t('signal_members.full_name'))}</label>
                          <input class="input" id="edit_sig_name_${m.id}" name="full_name" type="text" maxlength="120" value="${e(m.full_name || '')}" dir="auto">
                        </div>
                        <div class="form-group">
                          <label class="form-label" for="edit_sig_phone_${m.id}">${e(t('signal_members.phone'))}</label>
                          <input class="input mono" dir="ltr" id="edit_sig_phone_${m.id}" name="phone_number" type="text" value="${e(m.phone_number || '')}">
                        </div>
                        <div class="form-group">
                          <label class="form-label" for="edit_sig_tg_${m.id}">${e(t('signal_members.tg_id'))}</label>
                          <input class="input mono" dir="ltr" id="edit_sig_tg_${m.id}" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" value="${e(m.telegram_id || '')}">
                        </div>
                        <div class="form-group">
                          <label class="form-label" for="edit_sig_status_${m.id}">${e(t('signal_members.col_status'))}</label>
                          <select class="select" id="edit_sig_status_${m.id}" name="is_active">
                            <option value="1"${m.is_active ? ' selected' : ''}>${e(t('common.active'))}</option>
                            <option value="0"${!m.is_active ? ' selected' : ''}>${e(t('common.paused'))}</option>
                          </select>
                        </div>
                      </div>
                      <div class="actions-row">
                        <button class="btn btn-primary btn-sm" type="submit">${e(t('common.save'))}</button>
                        <button class="btn btn-sm" type="button" data-toggle-target="${e(editRowId)}">${e(t('common.cancel'))}</button>
                      </div>
                    </form>
                  </td>
                </tr>`;
              }).join('') || `<tr><td colspan="6" class="empty-cell">${e(t('signal_members.empty'))}</td></tr>`}
            </tbody>
          </table>
        </div>
        <div class="pagination">
          <span>${e(t('signal_members.pagination_summary', { page: safePage, total_pages: totalPages, total: totalFiltered.toLocaleString() }))}</span>
          <div class="actions-row">
            ${safePage > 1 ? `<a class="btn btn-sm" href="/index.php?tab=signal_members&q=${encodeURIComponent(search)}&status=${encodeURIComponent(signalStatusFilter)}&sort=${encodeURIComponent(sort)}&page=${safePage - 1}">${e(t('users.btn_prev'))}</a>` : ''}
            ${safePage < totalPages ? `<a class="btn btn-sm" href="/index.php?tab=signal_members&q=${encodeURIComponent(search)}&status=${encodeURIComponent(signalStatusFilter)}&sort=${encodeURIComponent(sort)}&page=${safePage + 1}">${e(t('users.btn_next'))}</a>` : ''}
          </div>
        </div>
      </section>`;
  } else if (tab === 'signal_send') {
    const defaultPost = `${config.video_channel}/${config.video_message_id}`;
    const templateSample = t('signal_send.message_placeholder');
    const signalHistory = auditLogs.filter((l) => l.action === 'send_signal').slice(0, 8);
    bodyHtml = `
      ${signalSetupMissing ? `<div class="alert alert-warn">${e(t('signal_members.setup_missing'))}</div>` : ''}
      ${signalReport ? `<div class="alert ${signalReport.failed > 0 ? 'alert-warn' : 'alert-success'}">
        <strong>${e(t('signal_send.report_title'))}</strong>
        ${e(t('signal_send.report_summary', {
          active: signalReport.active,
          targeted: signalReport.targeted,
          sent: signalReport.sent,
          failed: signalReport.failed,
          unresolved: signalReport.unresolved,
        }))}
        ${signalReport.sample_error ? `<div class="mono" dir="ltr" style="margin-top: 6px; font-size: 12px;">${e(t('broadcast.last_error', { error: signalReport.sample_error }))}</div>` : ''}
      </div>` : ''}
      <div class="two-col">
        <section class="card card-pad">
          <h2 class="card-title">${e(t('signal_send.title'))}</h2>
          <p class="card-sub" style="margin-bottom: 18px;">${e(t('signal_send.sub', { active: signalStats.active.toLocaleString(), reachable: signalStats.with_tg_id.toLocaleString() }))}</p>
          <form method="post" action="/index.php?tab=signal_send">
            <input type="hidden" name="action" value="send_signal">
            <div class="form-grid">
              <div class="form-group">
                <label class="form-label" for="signal_mode_select">${e(t('signal_send.mode_label'))}</label>
                <select class="select" id="signal_mode_select" name="mode">
                  <option value="text">${e(t('signal_send.mode_text'))}</option>
                  <option value="photo">${e(t('signal_send.mode_photo'))}</option>
                  <option value="copy">${e(t('signal_send.mode_copy'))}</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label" for="signal_target_select">${e(t('signal_send.target_label'))}</label>
                <select class="select" id="signal_target_select" name="target">
                  <option value="all_active">${e(t('signal_send.target_all_active', { count: signalStats.active.toLocaleString() }))}</option>
                  <option value="test">${e(t('signal_send.target_test'))}</option>
                </select>
              </div>
            </div>
            <div class="form-group" id="signal_test_target_group" style="display: none;">
              <label class="form-label" for="signal_test_tg_id">${e(t('signal_send.test_id_label'))}</label>
              <input class="input mono" dir="ltr" id="signal_test_tg_id" name="test_telegram_id" type="text" inputmode="numeric" placeholder="6249628261">
            </div>
            <div class="form-group" id="signal_photo_url_group" style="display: none;">
              <label class="form-label" for="signal_photo_url">${e(t('signal_send.photo_url_label'))}</label>
              <input class="input mono" dir="ltr" id="signal_photo_url" name="photo_url" type="url" placeholder="https://example.com/chart.png">
              <div class="help-text">${e(t('signal_send.photo_url_help'))}</div>
            </div>
            <div class="form-group" id="signal_post_link_group" style="display: none;">
              <label class="form-label" for="signal_post_link">${e(t('signal_send.post_link_label'))}</label>
              <input class="input mono" dir="ltr" id="signal_post_link" name="post_link" type="text" value="${e(defaultPost)}">
              <div class="help-text">${e(t('replies.post_url_help'))}</div>
            </div>
            <div class="form-group" id="signal_message_group">
              <div class="signal-composer-helpers" style="margin-bottom: 5px;">
                <label class="form-label" for="signal_message_text">${e(t('signal_send.message_label'))}</label>
                <button class="btn btn-xs" type="button" data-insert-signal-template="${e(templateSample)}">${e(t('signal_send.btn_insert_template'))}</button>
              </div>
              <textarea class="textarea" id="signal_message_text" name="message_text" rows="6" dir="auto" placeholder="${e(templateSample)}"></textarea>
            </div>
            <div class="form-group">
              <label class="checkbox-label">
                <input type="checkbox" name="confirm_send" value="1" required>
                <span>${e(t('signal_send.confirm_check'))}</span>
              </label>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('signal_send.btn_submit'))}</button>
          </form>
        </section>

        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${e(t('signal_send.summary_title'))}</h2>
              <p class="card-sub">${e(t('signal_send.summary_sub'))}</p>
            </div>
            <a class="btn btn-sm" href="/index.php?tab=signal_members">${e(t('signal_send.manage_members'))}</a>
          </div>
          <div class="card-pad" style="padding-bottom: 10px;">
            <div class="signal-summary-list">
              <div class="signal-summary-row">
                <span class="signal-summary-label">${e(t('signal_members.stat_total'))}</span>
                <span class="signal-summary-value">${e(signalStats.total.toLocaleString())}</span>
              </div>
              <div class="signal-summary-row">
                <span class="signal-summary-label">${e(t('signal_members.stat_active'))}</span>
                <span class="signal-summary-value">${e(signalStats.active.toLocaleString())}</span>
              </div>
              <div class="signal-summary-row">
                <span class="signal-summary-label">${e(t('signal_members.stat_reachable'))}</span>
                <span class="signal-summary-value">${e(signalStats.with_tg_id.toLocaleString())}</span>
              </div>
            </div>
            <p class="help-text" style="margin: 0 0 14px;">${e(t('signal_send.sync_hint'))}</p>
            <div class="section-heading" style="margin-top: 6px;">${e(t('signal_send.history_title'))}</div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>${e(t('signal_send.col_admin'))}</th>
                  <th>${e(t('signal_send.col_mode'))}</th>
                  <th>${e(t('signal_send.col_result'))}</th>
                  <th>${e(t('signal_send.col_time'))}</th>
                </tr>
              </thead>
              <tbody>
                ${signalHistory.map((h) => {
                  let det: { sent?: number; targeted?: number; failed?: number } = {};
                  try {
                    det = h.details_json ? JSON.parse(h.details_json) : {};
                  } catch {}
                  const failedVal = Number(det.failed || 0);
                  return `<tr>
                    <td class="mono" dir="ltr">${e(h.admin_username)}</td>
                    <td class="code-key" dir="ltr">${e(h.target)}</td>
                    <td class="mono" dir="ltr">
                      <span class="status-inline ${failedVal > 0 ? 'status-inline--warn' : 'status-inline--ok'}">
                        <span class="status-dot ${failedVal > 0 ? 'status-dot--warn' : 'status-dot--ok'}"></span>
                        <span>${Number(det.sent || 0)}/${Number(det.targeted || 0)}</span>
                      </span>
                    </td>
                    <td class="mono" dir="ltr">${e(formatTs(h.created_at, config.timezone))}</td>
                  </tr>`;
                }).join('') || `<tr><td colspan="4" class="empty-cell">${e(t('signal_send.history_empty'))}</td></tr>`}
              </tbody>
            </table>
          </div>
        </section>
      </div>`;
  } else if (tab === 'admins') {
    const isSuperadmin = currentAdmin.role === 'superadmin';
    bodyHtml = `
      <section class="card" aria-label="${e(t('admins.bot_section_title'))}">
        <div class="card-header">
          <div>
            <h2 class="card-title">${e(t('admins.bot_section_title'))} (${botAdminsList.length})</h2>
            <p class="card-sub">${e(t('admins.bot_section_sub'))}</p>
          </div>
        </div>
        ${isSuperadmin ? `
          <div class="toolbar">
            <form class="bot-admin-add-form" method="post" action="/index.php?tab=admins" autocomplete="off">
              <input type="hidden" name="action" value="add_bot_admin">
              <div class="form-group">
                <label class="form-label" for="bot_tg_id">${e(t('admins.bot_id_label'))}</label>
                <input class="input mono" dir="ltr" id="bot_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" required placeholder="${e(t('admins.bot_id_placeholder'))}">
              </div>
              <div class="form-group">
                <label class="form-label" for="bot_tg_label">${e(t('admins.bot_label'))}</label>
                <input class="input" id="bot_tg_label" name="label" type="text" maxlength="80" placeholder="${e(t('admins.bot_label_placeholder'))}">
              </div>
              <div class="form-group">
                <label class="form-label" for="bot_tg_note">${e(t('admins.bot_note'))}</label>
                <input class="input" id="bot_tg_note" name="note" type="text" maxlength="160" placeholder="${e(t('admins.bot_note_placeholder'))}">
              </div>
              <div class="bot-admin-submit-wrap">
                <button class="btn btn-primary" type="submit">${e(t('admins.bot_btn_add'))}</button>
              </div>
            </form>
          </div>` : `
          <div class="card-pad" style="padding-bottom: 0;">
            <div class="alert alert-info" style="margin-bottom: 12px;">${e(t('admins.readonly_notice'))}</div>
          </div>`}
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${e(t('admins.bot_col_id'))}</th>
                <th>${e(t('admins.bot_col_label'))}</th>
                <th>${e(t('admins.bot_col_note'))}</th>
                <th>${e(t('admins.bot_col_added'))}</th>
                ${isSuperadmin ? `<th>${e(t('admins.col_action'))}</th>` : ''}
              </tr>
            </thead>
            <tbody>
              ${botAdminsList.map((ba) => {
                const editRowId = `edit-bot-admin-${ba.telegram_id}`;
                return `<tr>
                  <td>
                    <div class="id-copy-cell">
                      <span class="mono cell-primary" dir="ltr">${e(ba.telegram_id)}</span>
                      <button class="btn btn-xs btn-copy" type="button" data-copy="${e(ba.telegram_id)}" data-label-default="${e(copyLbl)}" data-label-copied="${e(copiedLbl)}">
                        ${copyIcon}
                        <span class="copy-text">${e(copyLbl)}</span>
                      </button>
                    </div>
                  </td>
                  <td dir="auto">${e(ba.label || t('common.dash'))}</td>
                  <td class="cell-sub" style="font-size: 12.5px;" dir="auto">${e(ba.note || t('common.dash'))}</td>
                  <td class="mono" dir="ltr">${e(ba.added_at ? formatTs(ba.added_at, config.timezone) : t('common.dash'))}</td>
                  ${isSuperadmin ? `<td>
                    <div class="actions-row">
                      <button class="btn btn-sm" type="button" data-toggle-target="${e(editRowId)}" aria-expanded="false">${e(t('admins.btn_edit'))}</button>
                      <form class="inline-form" method="post" action="/index.php?tab=admins" data-confirm="${e(t('admins.bot_confirm_remove', { id: ba.telegram_id }))}">
                        <input type="hidden" name="action" value="remove_bot_admin">
                        <input type="hidden" name="telegram_id" value="${e(ba.telegram_id)}">
                        <button class="btn btn-danger btn-sm" type="submit">${e(t('admins.btn_delete'))}</button>
                      </form>
                    </div>
                  </td>` : ''}
                </tr>
                ${isSuperadmin ? `<tr class="inline-edit-row" id="${e(editRowId)}" hidden>
                  <td colspan="5">
                    <form class="inline-edit-panel" method="post" action="/index.php?tab=admins" autocomplete="off">
                      <input type="hidden" name="action" value="update_bot_admin">
                      <input type="hidden" name="original_telegram_id" value="${e(ba.telegram_id)}">
                      <div class="bot-admin-add-form">
                        <div class="form-group">
                          <label class="form-label" for="edit_ba_id_${e(ba.telegram_id)}">${e(t('admins.bot_id_label'))}</label>
                          <input class="input mono" dir="ltr" id="edit_ba_id_${e(ba.telegram_id)}" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" required value="${e(ba.telegram_id)}">
                        </div>
                        <div class="form-group">
                          <label class="form-label" for="edit_ba_label_${e(ba.telegram_id)}">${e(t('admins.bot_label'))}</label>
                          <input class="input" id="edit_ba_label_${e(ba.telegram_id)}" name="label" type="text" maxlength="80" value="${e(ba.label)}">
                        </div>
                        <div class="form-group">
                          <label class="form-label" for="edit_ba_note_${e(ba.telegram_id)}">${e(t('admins.bot_note'))}</label>
                          <input class="input" id="edit_ba_note_${e(ba.telegram_id)}" name="note" type="text" maxlength="160" value="${e(ba.note)}">
                        </div>
                        <div class="actions-row">
                          <button class="btn btn-primary btn-sm" type="submit">${e(t('common.save'))}</button>
                          <button class="btn btn-sm" type="button" data-toggle-target="${e(editRowId)}">${e(t('common.cancel'))}</button>
                        </div>
                      </div>
                    </form>
                  </td>
                </tr>` : ''}`;
              }).join('') || `<tr><td colspan="${isSuperadmin ? '5' : '4'}" class="empty-cell">${e(t('admins.bot_empty'))}</td></tr>`}
            </tbody>
          </table>
        </div>
      </section>

      <div class="two-col">
        <section class="card card-pad">
          <h2 class="card-title">${e(t('admins.change_pw_title'))}</h2>
          <p class="card-sub" style="margin-bottom: 16px;">${e(t('admins.signed_in_as', { username: currentAdmin.username, role: roleLabel }))}</p>
          <form method="post" action="/index.php?tab=admins">
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
              <label class="form-label" for="current_password">${e(t('admins.current_pw'))}</label>
              <div class="pw-field">
                <input class="input" dir="ltr" id="current_password" name="current_password" type="password" required>
                <button class="pw-toggle-btn" type="button" data-pw-toggle="current_password" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="new_password">${e(t('admins.new_pw'))}</label>
              <div class="pw-field">
                <input class="input" dir="ltr" id="new_password" name="new_password" type="password" required minlength="10">
                <button class="pw-toggle-btn" type="button" data-pw-toggle="new_password" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
              </div>
            </div>
            <div class="form-group">
              <label class="form-label" for="confirm_password">${e(t('admins.confirm_pw'))}</label>
              <div class="pw-field">
                <input class="input" dir="ltr" id="confirm_password" name="confirm_password" type="password" required minlength="10">
                <button class="pw-toggle-btn" type="button" data-pw-toggle="confirm_password" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
              </div>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('admins.btn_update_pw'))}</button>
          </form>
          ${isSuperadmin ? `
            <div class="section-heading" style="margin-top: 26px;">${e(t('admins.create_heading'))}</div>
            <form method="post" action="/index.php?tab=admins" autocomplete="off">
              <input type="hidden" name="action" value="create_admin">
              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label" for="new_username">${e(t('admins.username'))}</label>
                  <input class="input mono" dir="ltr" id="new_username" name="username" type="text" required placeholder="operator1">
                </div>
                <div class="form-group">
                  <label class="form-label" for="new_display_name">${e(t('admins.display_name'))}</label>
                  <input class="input" id="new_display_name" name="display_name" type="text" placeholder="${e(t('admins.display_name_placeholder'))}">
                </div>
                <div class="form-group">
                  <label class="form-label" for="new_admin_tg_id">${e(t('admins.telegram_id_optional'))}</label>
                  <input class="input mono" dir="ltr" id="new_admin_tg_id" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" placeholder="${e(t('admins.telegram_id_placeholder'))}">
                </div>
                <div class="form-group">
                  <label class="form-label" for="new_role">${e(t('admins.role'))}</label>
                  <select class="select" id="new_role" name="role">
                    <option value="admin">${e(t('role.admin'))}</option>
                    <option value="superadmin">${e(t('role.superadmin'))}</option>
                  </select>
                </div>
                <div class="form-group full">
                  <label class="form-label" for="admin_init_pw">${e(t('admins.password_min'))}</label>
                  <div class="pw-field">
                    <input class="input" dir="ltr" id="admin_init_pw" name="password" type="password" required minlength="10">
                    <button class="pw-toggle-btn" type="button" data-pw-toggle="admin_init_pw" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
                  </div>
                </div>
              </div>
              <div class="form-group" style="margin-bottom: 14px;">
                <label class="checkbox-label">
                  <input type="checkbox" name="sync_to_bot" value="1" checked>
                  <span>${e(t('admins.sync_to_bot'))}</span>
                </label>
              </div>
              <button class="btn btn-primary" type="submit">${e(t('admins.btn_add_admin'))}</button>
            </form>` : ''}
        </section>
        <section class="card">
          <div class="card-header">
            <div>
              <h2 class="card-title">${e(t('admins.list_title', { count: admins.length }))}</h2>
              <p class="card-sub">${e(t('admins.list_sub'))}</p>
            </div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>${e(t('admins.col_username'))}</th>
                  <th>${e(t('admins.col_tg_id'))}</th>
                  <th>${e(t('admins.col_role'))}</th>
                  <th>${e(t('admins.col_status'))}</th>
                  <th>${e(t('admins.col_last_login'))}</th>
                  ${isSuperadmin ? `<th>${e(t('admins.col_action'))}</th>` : ''}
                </tr>
              </thead>
              <tbody>
                ${admins.map((a) => {
                  const isSelf = a.id === currentAdmin.id;
                  const editPanelId = `edit-panel-admin-${a.id}`;
                  return `<tr>
                    <td>
                      <div class="cell-primary mono" dir="ltr">${e(a.username)}</div>
                      <div class="cell-sub">${e(a.display_name)}</div>
                    </td>
                    <td>
                      ${a.telegram_id ? `<div class="id-copy-cell">
                        <span class="mono" dir="ltr">${e(a.telegram_id)}</span>
                        <button class="btn btn-xs btn-copy" type="button" data-copy="${e(a.telegram_id)}" data-label-default="${e(copyLbl)}" data-label-copied="${e(copiedLbl)}">${copyIcon}<span class="copy-text">${e(copyLbl)}</span></button>
                      </div>` : `<span class="cell-sub">${e(t('common.dash'))}</span>`}
                    </td>
                    <td>${e(t(a.role === 'superadmin' ? 'role.superadmin' : 'role.admin'))}</td>
                    <td>
                      <span class="status-inline ${a.is_active ? 'status-inline--ok' : 'status-inline--warn'}">
                        <span class="status-dot ${a.is_active ? 'status-dot--ok' : 'status-dot--warn'}"></span>
                        <span>${e(a.is_active ? t('common.active') : t('common.disabled'))}</span>
                      </span>
                    </td>
                    <td class="mono" dir="ltr">${e(formatTs(a.last_login_at, config.timezone))}</td>
                    ${isSuperadmin ? `<td>
                      <div class="actions-row">
                        <button class="btn btn-sm" type="button" data-toggle-target="${e(editPanelId)}" aria-expanded="false">${e(t('admins.btn_edit'))}</button>
                        ${!isSelf ? `<form class="inline-form" method="post" action="/index.php?tab=admins">
                          <input type="hidden" name="action" value="toggle_admin">
                          <input type="hidden" name="target_admin_id" value="${a.id}">
                          <input type="hidden" name="next_active" value="${a.is_active ? '0' : '1'}">
                          <button class="btn btn-sm" type="submit">${e(a.is_active ? t('admins.btn_disable') : t('admins.btn_enable'))}</button>
                        </form>
                        <form class="inline-form" method="post" action="/index.php?tab=admins" data-confirm="${e(t('admins.confirm_delete', { username: a.username }))}">
                          <input type="hidden" name="action" value="delete_admin">
                          <input type="hidden" name="target_admin_id" value="${a.id}">
                          <button class="btn btn-danger btn-sm" type="submit">${e(t('admins.btn_delete'))}</button>
                        </form>` : `<span class="kpi-label">${e(t('common.current'))}</span>`}
                      </div>
                    </td>` : ''}
                  </tr>
                  ${isSuperadmin ? `<tr class="inline-edit-row" id="${e(editPanelId)}" hidden>
                    <td colspan="6">
                      <form class="inline-edit-panel" method="post" action="/index.php?tab=admins" autocomplete="off">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="target_admin_id" value="${a.id}">
                        <div class="inline-edit-heading">${e(t('admins.edit_title', { username: a.username }))}</div>
                        <div class="form-grid">
                          <div class="form-group">
                            <label class="form-label" for="edit_pa_name_${a.id}">${e(t('admins.display_name'))}</label>
                            <input class="input" id="edit_pa_name_${a.id}" name="display_name" type="text" required value="${e(a.display_name)}">
                          </div>
                          <div class="form-group">
                            <label class="form-label" for="edit_pa_tg_${a.id}">${e(t('admins.telegram_id_optional'))}</label>
                            <input class="input mono" dir="ltr" id="edit_pa_tg_${a.id}" name="telegram_id" type="text" inputmode="numeric" pattern="[0-9]{4,20}" value="${e(a.telegram_id || '')}" placeholder="${e(t('admins.telegram_id_placeholder'))}">
                          </div>
                          <div class="form-group">
                            <label class="form-label" for="edit_pa_role_${a.id}">${e(t('admins.role'))}</label>
                            <select class="select" id="edit_pa_role_${a.id}" name="role">
                              <option value="admin"${a.role === 'admin' ? ' selected' : ''}>${e(t('role.admin'))}</option>
                              <option value="superadmin"${a.role === 'superadmin' ? ' selected' : ''}>${e(t('role.superadmin'))}</option>
                            </select>
                          </div>
                          <div class="form-group">
                            <label class="form-label" for="edit_pa_pw_${a.id}">${e(t('admins.edit_new_pw_optional'))}</label>
                            <div class="pw-field">
                              <input class="input" dir="ltr" id="edit_pa_pw_${a.id}" name="new_password" type="password" minlength="10">
                              <button class="pw-toggle-btn" type="button" data-pw-toggle="edit_pa_pw_${a.id}" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
                            </div>
                          </div>
                        </div>
                        <div class="actions-row">
                          <button class="btn btn-primary btn-sm" type="submit">${e(t('admins.edit_save'))}</button>
                          <button class="btn btn-sm" type="button" data-toggle-target="${e(editPanelId)}">${e(t('common.cancel'))}</button>
                        </div>
                      </form>
                    </td>
                  </tr>` : ''}`;
                }).join('')}
              </tbody>
            </table>
          </div>
        </section>
      </div>`;
  } else if (tab === 'settings') {
    const isSuperadmin = currentAdmin.role === 'superadmin';
    bodyHtml = `
      <section class="card card-pad" style="max-width: 820px;">
        <h2 class="card-title">${e(t('settings.title'))}</h2>
        <p class="card-sub" style="margin-bottom: 18px;">${e(t('settings.sub'))}</p>
        <form method="post" action="/index.php?tab=settings" autocomplete="off">
          <input type="hidden" name="action" value="save_settings">
          <div class="form-grid">
            <div class="form-group">
              <label class="form-label" for="panel_title">${e(t('settings.panel_title'))}</label>
              <input class="input" id="panel_title" name="panel_title" type="text" required value="${e(panelTitle)}">
            </div>
            <div class="form-group">
              <label class="form-label" for="timezone">${e(t('settings.timezone'))}</label>
              <input class="input mono" dir="ltr" id="timezone" name="timezone" type="text" required value="${e(config.timezone)}">
            </div>
            <div class="form-group">
              <label class="form-label" for="video_channel">${e(t('settings.video_channel'))}</label>
              <input class="input mono" dir="ltr" id="video_channel" name="video_channel" type="text" required value="${e(config.video_channel)}">
            </div>
            <div class="form-group">
              <label class="form-label" for="video_message_id">${e(t('settings.video_message_id'))}</label>
              <input class="input mono" dir="ltr" id="video_message_id" name="video_message_id" type="number" min="1" required value="${config.video_message_id}">
            </div>
            <div class="form-group">
              <label class="form-label" for="results_channel_link">${e(t('settings.results_link'))}</label>
              <input class="input mono" dir="ltr" id="results_channel_link" name="results_channel_link" type="url" value="${e(config.results_channel_link)}">
            </div>
            <div class="form-group">
              <label class="form-label" for="admin_telegram_ids">${e(t('settings.admin_tg_ids'))}</label>
              <input class="input mono" dir="ltr" id="admin_telegram_ids" name="admin_telegram_ids" type="text" value="${e(config.admin_telegram_ids)}">
            </div>
          </div>
          ${isSuperadmin ? `
            <div class="section-heading">${e(t('settings.secret_heading'))}</div>
            <div class="form-grid">
              <div class="form-group full">
                <label class="form-label" for="supabase_url">${e(t('settings.supabase_url'))}</label>
                <input class="input mono" dir="ltr" id="supabase_url" name="supabase_url" type="url" value="${e(config.supabase_url)}" placeholder="https://xxxxx.supabase.co">
              </div>
              <div class="form-group">
                <label class="form-label" for="new_supabase_key">${e(t('settings.new_supabase_key'))} <span class="help-text mono" dir="ltr">(${e(t('settings.current_masked', { masked: maskSecret(config.supabase_service_key) || t('common.not_set') }))})</span></label>
                <div class="pw-field">
                  <input class="input mono" dir="ltr" id="new_supabase_key" name="new_supabase_key" type="password" placeholder="${e(t('settings.leave_blank'))}">
                  <button class="pw-toggle-btn" type="button" data-pw-toggle="new_supabase_key" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label" for="new_bot_token">${e(t('settings.new_bot_token'))} <span class="help-text mono" dir="ltr">(${e(t('settings.current_masked', { masked: maskSecret(config.telegram_bot_token) || t('common.not_set') }))})</span></label>
                <div class="pw-field">
                  <input class="input mono" dir="ltr" id="new_bot_token" name="new_bot_token" type="password" placeholder="${e(t('settings.leave_blank'))}">
                  <button class="pw-toggle-btn" type="button" data-pw-toggle="new_bot_token" aria-label="${e(showPwLbl)}" data-label-show="${e(showPwLbl)}" data-label-hide="${e(hidePwLbl)}">${eyeIcon}</button>
                </div>
              </div>
            </div>
            <button class="btn btn-primary" type="submit">${e(t('settings.btn_save'))}</button>` : `<div class="alert alert-info">${e(t('settings.readonly_notice'))}</div>`}
        </form>
      </section>`;
  } else {
    bodyHtml = `
      <section class="card">
        <div class="card-header">
          <div>
            <h2 class="card-title">${e(t('audit.title'))}</h2>
            <p class="card-sub">${e(t('audit.sub'))}</p>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>${e(t('audit.col_id'))}</th>
                <th>${e(t('audit.col_time'))}</th>
                <th>${e(t('audit.col_admin'))}</th>
                <th>${e(t('audit.col_action'))}</th>
                <th>${e(t('audit.col_target'))}</th>
                <th>${e(t('audit.col_details'))}</th>
                <th>${e(t('audit.col_ip'))}</th>
              </tr>
            </thead>
            <tbody>
              ${auditLogs.slice(0, 80).map((log) => `<tr>
                <td class="mono" dir="ltr">${log.id}</td>
                <td class="mono" dir="ltr">${e(formatTs(log.created_at, config.timezone))}</td>
                <td class="mono" dir="ltr">${e(log.admin_username)}</td>
                <td><span class="code-key">${e(log.action)}</span></td>
                <td class="mono" dir="auto">${e(log.target || t('common.dash'))}</td>
                <td class="mono" dir="ltr" style="max-width: 280px; word-break: break-word; font-size: 11.5px;">${e(log.details_json || t('common.dash'))}</td>
                <td class="mono" dir="ltr">${e(log.ip_address)}</td>
              </tr>`).join('') || `<tr><td colspan="7" class="empty-cell">${e(t('audit.empty'))}</td></tr>`}
            </tbody>
          </table>
        </div>
      </section>`;
  }

  return `<!doctype html>
<html lang="${e(lang)}" dir="${dir}" data-theme="${theme}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>${e(currentPageLabel)} — ${e(panelTitle)}</title>
  ${themeHeadScript}
  ${lang === 'fa' ? '<link rel="preload" href="/font/Webfonts/fonts/woff2/YekanBakh-Regular.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/font/Webfonts/fonts/woff2/YekanBakh-Bold.woff2" as="font" type="font/woff2" crossorigin>' : ''}
  <link rel="stylesheet" href="/assets/style.css?v=1.5.0">
</head>
<body data-confirm-default="${e(t('common.confirm_default'))}">
  <div class="sidebar-backdrop" id="timo-sidebar-backdrop"></div>
  <div class="app-layout">
    <aside class="sidebar" id="timo-sidebar">
      <div>
        <div class="sidebar-brand">
          <div class="brand-row">
            <div class="brand-badge">T</div>
            <div>
              <div class="brand-title" style="font-size: 15px;">${e(panelTitle)}</div>
              <div class="brand-sub mono" dir="ltr">/</div>
            </div>
          </div>
        </div>
        <div class="nav-section-label">${e(t('nav.section_workspace'))}</div>
        <nav class="nav-list" aria-label="${e(t('nav.aria_label'))}">
          ${workspaceNav.map(([slug, label]) => `<a class="nav-link ${tab === slug ? 'active' : ''}" href="/index.php?tab=${slug}"><span class="nav-icon" aria-hidden="true">${navIcons[slug] || ''}</span><span>${e(label)}</span></a>`).join('')}
          <div class="nav-group ${isSignalTab ? 'is-open is-current' : 'is-open'}" data-nav-group="signals" ${isSignalTab ? 'data-force-open="1"' : ''}>
            <button type="button" class="nav-link nav-parent-btn ${isSignalTab ? 'active' : ''}" data-submenu-toggle="timo-signal-submenu" aria-expanded="true" aria-controls="timo-signal-submenu">
              <span class="nav-icon" aria-hidden="true">${navIcons.signals}</span>
              <span class="nav-parent-label">${e(t('nav.signals'))}</span>
              <svg class="nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="nav-submenu" id="timo-signal-submenu">
              ${signalSubNav.map(([subSlug, subLabel]) => `<a class="nav-sublink ${tab === subSlug ? 'active' : ''}" href="/index.php?tab=${subSlug}"><span class="nav-subdot" aria-hidden="true"></span><span>${e(subLabel)}</span></a>`).join('')}
            </div>
          </div>
        </nav>
        <div class="nav-section-label" style="margin-top: 10px;">${e(t('nav.section_system'))}</div>
        <nav class="nav-list" aria-label="${e(t('nav.section_system'))}">
          ${systemNav.map(([slug, label]) => `<a class="nav-link ${tab === slug ? 'active' : ''}" href="/index.php?tab=${slug}"><span class="nav-icon" aria-hidden="true">${navIcons[slug] || ''}</span><span>${e(label)}</span></a>`).join('')}
        </nav>
      </div>
      <div class="sidebar-footer">
        <div class="admin-profile-row">
          <div class="admin-avatar" aria-hidden="true">${e(adminInitial)}</div>
          <div class="admin-chip">
            <strong>${e(adminDisplay)}</strong>
            <span class="mono" dir="ltr">@${e(currentAdmin.username)}</span>
            <span> · ${e(roleLabel)}</span>
          </div>
        </div>
        <form method="post" action="/logout.php">
          <button class="btn btn-sm btn-block" type="submit">${e(t('nav.sign_out'))}</button>
        </form>
      </div>
    </aside>

    <div class="main-wrap">
      <header class="topbar">
        <div class="topbar-left">
          <button class="menu-toggle" id="timo-menu-toggle" type="button" aria-label="${e(t('header.menu'))}" aria-expanded="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            <span>${e(t('header.menu'))}</span>
          </button>
          <div class="topbar-breadcrumb">
            <span class="hidden-xs">${e(panelTitle)}</span>
            <span class="topbar-sep">/</span>
            <h1 class="page-title">${e(currentPageLabel)}</h1>
          </div>
        </div>
        <div class="topbar-actions">
          <a class="btn btn-primary btn-sm" href="/download-php-panel.zip" download="timo-panel-php.zip">${lang === 'fa' ? 'دانلود فایل‌های PHP (.zip)' : 'Download PHP (.zip)'}</a>
          ${renderLangSwitcher(req, lang)}
          ${renderThemeToggle(lang)}
          <div class="mono topbar-meta" dir="ltr">Timo Panel · Node ${e(process.version)}</div>
        </div>
      </header>
      <main class="content">
        ${flash ? `<div class="alert alert-${flash.type === 'error' ? 'error' : flash.type === 'success' ? 'success' : 'info'}">${e(flash.message)}</div>` : ''}
        ${dataError ? `<div class="alert alert-error">${e(t('msg.unable_load', { error: dataError }))}</div>` : ''}
        ${bodyHtml}
      </main>
    </div>
  </div>
  <script src="/assets/app.js?v=1.5.0"></script>
</body>
</html>`;
}

app.listen(3000, '0.0.0.0', () => {
  console.log('Timo Bot Admin Panel listening on http://0.0.0.0:3000');
});
