// Build gate: load the COMPILED ffmpeg.wasm core in a real browser and assert which codecs it
// actually registered. Runs in `npm run deploy` between setup:ffmpeg and assemble, so a core that
// silently regained an excluded codec can never reach deploy/.
//
// Why a browser and not `strings`: codec names prove nothing. libavcodec/codec_desc.c compiles an
// unconditional table of EVERY codec id with its short and long name, so a correctly-built core
// still contains the literals "eac3", "DCA (DTS Coherent Acoustics)", "libx264", "H.265 / HEVC".
// What decides whether a codec can actually be selected is registration in allcodecs.c's
// codec_list[], and the only honest way to read that is to ask ffmpeg itself. The core is built for
// web/worker (no ENVIRONMENT_IS_NODE), so it needs a browser rather than plain Node.
//
// Assertions:
//   1. every registered codec is AUDIO — the app remuxes video and never decodes or encodes it
//   2. no deliberately-excluded codec is present (the exclusion gate; editing DENY is a conscious act)
//   3. registered sets match ffmpeg-profiles/<profile>.env exactly, so profile and artifact can't drift
//   4. the artifact's own -version reports neither --enable-gpl nor --enable-nonfree (LGPL gate)
//
// Exit codes: 0 pass or skipped, 1 failed. Skips (with a warning) when there is no core to check or
// no browser available, so ordinary dev machines aren't blocked; set VERIFY_CORE=strict (or
// CI=true) to turn those skips into failures before a release.
import { createServer } from 'node:http';
import { readFile, access } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { extname, resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { homedir } from 'node:os';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const profile = process.env.FFMPEG_PROFILE || 'nextcloud-audio';
const coreDir = resolve(root, process.env.FFMPEG_OUT_DIR || 'ffmpeg');
const strict = process.env.VERIFY_CORE === 'strict' || process.env.CI === 'true';
const TIMEOUT_MS = 120_000;

// Codecs excluded on purpose. Adding one back must be a deliberate edit here and in the profile —
// that friction is the point.
const DENY = ['eac3', 'dca', 'truehd', 'mlp', 'libfdk_aac'];

const die = (msg) => {
  console.error(`[verify-core] FAIL: ${msg}`);
  process.exit(1);
};
const skip = (msg) => {
  if (strict) die(`${msg} (VERIFY_CORE=strict)`);
  console.warn(`[verify-core] SKIP: ${msg}`);
  process.exit(0);
};

const exists = (p) => access(p).then(() => true, () => false);

if (!(await exists(resolve(coreDir, 'ffmpeg-core.wasm')))) {
  skip(`no core at ${coreDir} — nothing to verify (run: npm run build:ffmpeg)`);
}

// ---- expected sets, read from the profile exactly the way build.sh reads it -------------------
const profilePath = resolve(root, 'ffmpeg-profiles', `${profile}.env`);
if (!(await exists(profilePath))) die(`no profile at ${profilePath}`);

let conf;
try {
  conf = execFileSync('bash', ['-c', `set -eu; . "$1"; printf '%s' "$FFMPEG_CONF"`, '_', profilePath], {
    encoding: 'utf8',
  });
} catch (e) {
  die(`could not read FFMPEG_CONF from ${profilePath}: ${e.message}`);
}
const declared = (kind) => {
  const m = conf.match(new RegExp(`--enable-${kind}=([^\\s"]+)`));
  return new Set(m ? m[1].split(',').filter(Boolean) : []);
};
const expected = { decoder: declared('decoder'), encoder: declared('encoder') };
if (!expected.decoder.size || !expected.encoder.size) die('profile declares no decoders/encoders');

// ---- find a browser ---------------------------------------------------------------------------
const candidates = [
  process.env.CHROME_PATH,
  resolve(homedir(), '.cache/ms-playwright/chromium-1228/chrome-linux/chrome'),
  resolve(homedir(), '.cache/ms-playwright/chromium_headless_shell-1228/chrome-linux/headless_shell'),
  '/usr/bin/chromium',
  '/usr/bin/chromium-browser',
  '/usr/bin/google-chrome',
  '/usr/bin/google-chrome-stable',
].filter(Boolean);
let executablePath = null;
for (const c of candidates) if (await exists(c)) { executablePath = c; break; }
if (!executablePath) skip('no Chromium/Chrome found (set CHROME_PATH to one)');

let chromium;
try {
  ({ chromium } = await import('playwright-core'));
} catch {
  skip('playwright-core not installed (npm install)');
}

// ---- serve the core over http (ESM import + wasm fetch need a real origin) --------------------
const MIME = { '.js': 'text/javascript', '.wasm': 'application/wasm' };
const server = createServer(async (req, res) => {
  const url = (req.url ?? '/').split('?')[0];
  if (url === '/') return void res.writeHead(200, { 'content-type': 'text/html' }).end('<!doctype html>');
  try {
    const buf = await readFile(resolve(coreDir, url.slice(1)));
    res.writeHead(200, { 'content-type': MIME[extname(url)] ?? 'application/octet-stream' }).end(buf);
  } catch {
    res.writeHead(404).end();
  }
});
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const base = `http://127.0.0.1:${server.address().port}`;

// ---- ask the core what it has -----------------------------------------------------------------
const browser = await chromium.launch({ executablePath, args: ['--no-sandbox'] });
let raw;
try {
  const page = await browser.newPage();
  await page.goto(`${base}/`);
  raw = await Promise.race([
    page.evaluate(async (base) => {
      const { default: createFFmpegCore } = await import(`${base}/ffmpeg-core.js`);
      const out = [];
      const core = await createFFmpegCore({
        locateFile: (p) => `${base}/${p}`,
        print: (s) => out.push(s),
        printErr: (s) => out.push(s),
      });
      // The listings arrive through the core's own logger, not through Module.print — both are
      // wired up so this keeps working if that changes.
      core.setLogger?.((d) => out.push(typeof d === 'string' ? d : (d?.message ?? '')));
      // ffmpeg exit()s after each of these; emscripten surfaces that as an abort, which is
      // expected and harmless — the listing is already printed by then.
      for (const args of [['-hide_banner', '-decoders'], ['-hide_banner', '-encoders'], ['-version']]) {
        out.push(`##### ${args.join(' ')}`);
        try {
          core.exec(...args);
        } catch (e) {
          out.push(`[threw] ${e?.message ?? e}`);
        }
      }
      return out.join('\n');
    }, base),
    new Promise((_, rej) => setTimeout(() => rej(new Error('timed out')), TIMEOUT_MS)),
  ]);
} catch (e) {
  await browser.close().catch(() => {});
  server.close();
  die(`could not run the core: ${e.message}`);
}
await browser.close();
server.close();

if (process.env.VERIFY_CORE_DEBUG) console.error(`--- raw core output ---\n${raw}\n--- end ---`);

// ---- parse + assert ---------------------------------------------------------------------------
// Listing rows look like: " A....D aac                  AAC (Advanced Audio Coding)"
// The flag group is exactly 6 chars of [A-Z.]; the legend rows ("A..... = Audio") are filtered out
// because their next token is "=", not a codec name.
const sections = {};
let current = null;
for (const line of raw.split('\n')) {
  const head = line.match(/^##### (?:-hide_banner )?-(decoders|encoders|version)/);
  if (head) { current = head[1]; sections[current] = []; continue; }
  if (current) sections[current].push(line);
}
const parse = (name) => {
  const rows = [];
  for (const line of sections[name] ?? []) {
    const m = line.match(/^\s([A-Z.]{6})\s+([a-z0-9_]+)\s/);
    if (m) rows.push({ type: m[1][0], name: m[2] });
  }
  return rows;
};
const decoders = parse('decoders');
const encoders = parse('encoders');
const version = (sections.version ?? []).join('\n');

if (!decoders.length || !encoders.length) die('could not parse the codec listing — core did not run?');

const problems = [];

// 1. audio only
const nonAudio = [...decoders, ...encoders].filter((c) => c.type !== 'A');
if (nonAudio.length) {
  problems.push(`non-audio codec registered (this app must never decode/encode video): ${nonAudio.map((c) => `${c.type}:${c.name}`).join(' ')}`);
}

// 2. exclusion gate
const names = new Set([...decoders, ...encoders].map((c) => c.name));
const denied = DENY.filter((d) => names.has(d));
if (denied.length) problems.push(`deliberately-excluded codec present: ${denied.join(' ')}`);

// 3. profile <-> artifact
for (const [kind, got] of [['decoder', decoders], ['encoder', encoders]]) {
  const actual = new Set(got.map((c) => c.name));
  const missing = [...expected[kind]].filter((n) => !actual.has(n));
  const extra = [...actual].filter((n) => !expected[kind].has(n));
  if (missing.length) problems.push(`${kind}s declared in the profile but missing from the core: ${missing.join(' ')}`);
  if (extra.length) problems.push(`${kind}s in the core but not declared in the profile: ${extra.join(' ')}`);
}

// 4. LGPL gate
for (const flag of ['--enable-gpl', '--enable-nonfree']) {
  if (version.includes(flag)) problems.push(`core was configured with ${flag} — not redistributable under the AGPL`);
}
if (!/^configuration:/m.test(version)) problems.push('could not read the core\'s own configuration line');

if (problems.length) {
  for (const p of problems) console.error(`[verify-core] FAIL: ${p}`);
  process.exit(1);
}

console.log(
  `[verify-core] OK — profile '${profile}': ${decoders.length} decoders, ${encoders.length} encoders, ` +
    `all audio, none of [${DENY.join(' ')}], LGPL config.`
);
