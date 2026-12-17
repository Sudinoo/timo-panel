import fs from 'node:fs';
import path from 'node:path';

export type Lang = 'fa' | 'en';

function parsePhpLangFile(filePath: string): Record<string, string> {
  const src = fs.readFileSync(filePath, 'utf8');
  const map: Record<string, string> = {};
  const re = /^\s*'([^']+)'\s*=>\s*'((?:\\'|[^'])*)'\s*,/gm;
  let m: RegExpExecArray | null;
  while ((m = re.exec(src)) !== null) {
    const key = m[1];
    const val = m[2].replace(/\\'/g, "'").replace(/\\\\/g, '\\');
    map[key] = val;
  }
  return map;
}

const langCache: Record<Lang, Record<string, string>> = {
  fa: parsePhpLangFile(path.join(process.cwd(), 'lang', 'fa.php')),
  en: parsePhpLangFile(path.join(process.cwd(), 'lang', 'en.php')),
};

export function translate(
  lang: Lang,
  key: string,
  params: Record<string, string | number> = {}
): string {
  let text = langCache[lang]?.[key] ?? langCache.en?.[key] ?? key;
  for (const [k, v] of Object.entries(params)) {
    text = text.replaceAll(`{${k}}`, String(v));
  }
  return text;
}
