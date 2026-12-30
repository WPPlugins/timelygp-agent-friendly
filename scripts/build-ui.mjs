import { build } from 'esbuild';
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const rootDir = resolve(__dirname, '..');
const buildDir = resolve(rootDir, 'build');

mkdirSync(buildDir, { recursive: true });

await build({
  entryPoints: [resolve(rootDir, 'admin-ui/index.tsx')],
  outfile: resolve(buildDir, 'index.js'),
  bundle: true,
  format: 'iife',
  target: ['es2020'],
  jsxFactory: 'window.wp.element.createElement',
  jsxFragment: 'window.wp.element.Fragment',
  legalComments: 'none',
  minify: false,
});

const cssSrc = resolve(rootDir, 'admin-ui/styles.css');
const cssOut = resolve(buildDir, 'index.css');
copyFileSync(cssSrc, cssOut);

const jsBuf = readFileSync(resolve(buildDir, 'index.js'));
const cssBuf = readFileSync(cssOut);
const versionHash = createHash('sha256').update(jsBuf).update(cssBuf).digest('hex').slice(0, 16);

const assetPhp = `<?php\nreturn array(\n\t'dependencies' => array( 'wp-element', 'wp-i18n' ),\n\t'version'      => '${versionHash}',\n);\n`;
writeFileSync(resolve(buildDir, 'index.asset.php'), assetPhp, 'utf8');

console.log(`Built TimelyGP Agent Friendly Admin UI -> build/index.js & build/index.css (version: ${versionHash})`);
