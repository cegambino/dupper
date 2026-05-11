/**
 * Liest Produkte/Stühle und Produkte/Tische (je Infos.txt + Bilder)
 * und schreibt assets/js/catalog-products.generated.js
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.join(__dirname, '..');
const OUT = path.join(ROOT, 'assets', 'js', 'catalog-products.generated.js');
const PROD = path.join(ROOT, 'Produkte');

const CAT_MAP = {
  'Stühle': 'stuehle',
  'Tische': 'tische'
};

const MONO_PREFIX = { stuehle: 'S', tische: 'T' };

/** Eine zufällige Stückzahl pro Produkt (31–227), gilt für alle Varianten des Postens */
function randomStockPerProduct() {
  return 31 + Math.floor(Math.random() * (227 - 31 + 1));
}

function parseGermanPrice(raw) {
  if (!raw) return 0;
  const s = String(raw).trim().replace(/\s/g, '').replace(/€/g, '');
  // 1.618,50 or 1618,50 or 899
  const withComma = s.includes(',');
  let n = s;
  if (withComma) {
    const parts = s.split(',');
    const intPart = parts[0].replace(/\./g, '');
    n = `${intPart}.${parts[1] || '0'}`;
  } else {
    n = s.replace(/\./g, '');
  }
  const v = parseFloat(n);
  return Number.isFinite(v) ? Math.round(v * 100) / 100 : 0;
}

function extractVariants(fullText) {
  const lines = fullText.split(/\r?\n/);
  const variants = [];
  const reLine = /^\s*-\s*(.+?):\s*([\d.,]+)\s*€/;
  for (const line of lines) {
    const m = line.match(reLine);
    if (m) variants.push({ label: m[1].trim(), priceStr: m[2] });
  }
  if (variants.length > 0) {
    return variants.map(v => ({
      size: v.label,
      color: '—',
      price: parseGermanPrice(v.priceStr),
      stock: 0
    }));
  }
  const one = fullText.match(/Preis:\s*([\d.,]+)\s*€/i);
  if (one) {
    return [{ size: 'Stück', color: '—', price: parseGermanPrice(one[1]), stock: 0 }];
  }
  const ab = fullText.match(/(?:ab|Ab)\s*([\d.,]+)\s*€/);
  if (ab) {
    return [{ size: 'Stück', color: '—', price: parseGermanPrice(ab[1]), stock: 0 }];
  }
  return [{ size: 'Stück', color: '—', price: 0, stock: 0 }];
}

function parseInfos(text) {
  const lines = text.split(/\r?\n/);
  let title = '';
  const descKv = [];
  const prose = [];
  const funktionen = [];
  let phase = 'start';

  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];
    const t = line.trim();
    if (t.startsWith('Titel:')) {
      title = t.replace(/^Titel:\s*/, '').trim();
      continue;
    }
    if (t === 'Beschreibung:' || t.startsWith('Beschreibung:')) {
      phase = 'desc';
      continue;
    }
    if (t === 'Funktionen:' || t.startsWith('Funktionen:')) {
      phase = 'func';
      continue;
    }
    if (/^Preis:/i.test(t)) {
      phase = 'preis';
      continue;
    }
    if (phase === 'desc') {
      if (!t) continue;
      const kv = t.match(/^([^:]+):\s*(.+)$/);
      if (kv) descKv.push([kv[1].trim(), kv[2].trim()]);
      else prose.push(t);
    } else if (phase === 'func') {
      if (!t) continue;
      if (t.startsWith('-')) funktionen.push(t.replace(/^-\s*/, '').trim());
      else if (/^Preis:/i.test(t)) {
        phase = 'preis';
        i--;
      }
    }
  }

  const zustand = descKv.find(([k]) => /^zustand$/i.test(k))?.[1] || '';
  let tag = 'Masse';
  if (/neuware|neu\b/i.test(zustand)) tag = 'Neuware';
  else if (/b-ware|b ware/i.test(zustand)) tag = 'B-Ware';
  else if (/sehr gut/i.test(zustand)) tag = 'Sehr gut';
  else if (/gut\b/i.test(zustand)) tag = 'Gut';
  else if (zustand) tag = zustand.length > 24 ? zustand.slice(0, 22) + '…' : zustand;

  const herst = descKv.find(([k]) => /^hersteller$/i.test(k))?.[1] || '';
  const mod = descKv.find(([k]) => /^modell$/i.test(k))?.[1] || '';
  let shortSpec = [herst, mod].filter(Boolean).join(' · ');
  if (!shortSpec) shortSpec = prose[0] || title;
  if (shortSpec.length > 160) shortSpec = shortSpec.slice(0, 157) + '…';

  const specs = descKv.map(([k, v]) => [k, v]);
  if (funktionen.length) {
    specs.push(['Ausstattung / Funktionen', funktionen.join(' · ')]);
  }

  const variants = extractVariants(text);
  const minP = Math.min(...variants.map(v => v.price).filter(p => p > 0), Infinity);
  if (variants.length > 1 && Number.isFinite(minP)) {
    specs.push(['Varianten', `${variants.length} Preisoptionen (ab ${minP.toFixed(2).replace('.', ',')} € netto laut Liste)`]);
  }

  return { title, shortSpec, specs, variants, tag };
}

function listImages(dir) {
  let names = [];
  try {
    names = fs.readdirSync(dir, { withFileTypes: true })
      .filter(d => d.isFile())
      .map(d => d.name)
      .filter(n => /\.(jpe?g|png|webp|gif|svg)$/i.test(n) && !/^infos\.txt$/i.test(n));
  } catch {
    return [];
  }
  const order = (a, b) => a.localeCompare(b, 'de');
  names.sort(order);
  return names;
}

function buildProduct(catFolder, catKey, folderName) {
  const dir = path.join(PROD, catFolder, folderName);
  const infoPath = path.join(dir, 'Infos.txt');
  if (!fs.existsSync(infoPath)) return null;
  const text = fs.readFileSync(infoPath, 'utf8');
  const parsed = parseInfos(text);
  const stock = randomStockPerProduct();
  parsed.variants = parsed.variants.map(v => ({ ...v, stock }));
  const id = `${MONO_PREFIX[catKey]}-${folderName}`.replace(/[^a-zA-Z0-9_-]/g, '-').replace(/-+/g, '-');
  const imgs = listImages(dir);
  const base = `/Produkte/${encodeURIComponent(catFolder)}/${encodeURIComponent(folderName)}/`;
  const images = imgs.length ? imgs.map(f => ({ src: base + encodeURIComponent(f), alt: `${parsed.title} – ${f}` })) : undefined;

  return {
    id,
    cat: catKey,
    mono: 'P·000',
    tag: parsed.tag,
    title: parsed.title || folderName,
    shortSpec: parsed.shortSpec,
    specs: parsed.specs,
    variants: parsed.variants,
    ...(images ? { images } : {})
  };
}

function main() {
  const products = [];
  for (const catFolder of fs.readdirSync(PROD, { withFileTypes: true })) {
    if (!catFolder.isDirectory()) continue;
    const catKey = CAT_MAP[catFolder.name];
    if (!catKey) continue;
    const sub = path.join(PROD, catFolder.name);
    for (const fold of fs.readdirSync(sub, { withFileTypes: true })) {
      if (!fold.isDirectory()) continue;
      const p = buildProduct(catFolder.name, catKey, fold.name);
      if (p) products.push(p);
    }
  }

  products.sort((a, b) => {
    const ca = a.cat.localeCompare(b.cat);
    if (ca !== 0) return ca;
    return a.title.localeCompare(b.title, 'de');
  });

  let ns = 0;
  let nt = 0;
  for (const p of products) {
    if (p.cat === 'stuehle') {
      ns += 1;
      p.mono = `${MONO_PREFIX.stuehle}·${String(ns).padStart(3, '0')}`;
    } else {
      nt += 1;
      p.mono = `${MONO_PREFIX.tische}·${String(nt).padStart(3, '0')}`;
    }
  }

  const banner = `/** Automatisch erzeugt durch scripts/build-catalog.mjs — nicht manuell bearbeiten. Stückzahlen 31–227 pro Produkt bei jedem Build neu. */\n`;
  const body = `window.CATALOG_PRODUCTS = ${JSON.stringify(products)};\n`;
  fs.mkdirSync(path.dirname(OUT), { recursive: true });
  fs.writeFileSync(OUT, banner + body, 'utf8');
  console.log(`OK: ${products.length} Produkte → ${path.relative(ROOT, OUT)}`);
}

main();
