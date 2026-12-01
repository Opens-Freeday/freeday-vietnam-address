// `node tools/fetch-data.mjs [dd/mm/yyyy] [--from <dir>]`
//
// Builds plugin/data/ from the OFFICIAL list of administrative units published by
// the General Statistics Office (Cục Thống kê, Bộ Tài chính):
//   https://danhmuchanhchinh.nso.gov.vn/  — web service DMDVHC.asmx
//   (DanhMucTinh + DanhMucPhuongXa "đến ngày" = the date given, default today).
// Codes follow Quyết định 19/2025/QĐ-TTg (Bảng danh mục và mã số các đơn vị hành
// chính Việt Nam) and the later resolutions recorded in that registry.
//
// --from <dir>: use tinh.xml + xa.xml saved earlier (raw SOAP responses) instead of
// calling the service. The raw responses of a live run are saved to source/<date>/.
//
// Writes:
//   plugin/data/provinces.json      [{ code, key, name, short, type }]
//   plugin/data/wards/<code>.json   [[wardCode, "Phường …"], …]  (sorted by name)
//   plugin/data/meta.json           source, date, counts, sha256 of the responses
// and refuses to write when the result looks wrong (counts, duplicates, unknown province).
import { createHash } from "node:crypto";
import { mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from "node:fs";
import { join } from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = fileURLToPath(new URL("..", import.meta.url));
const DATA = join(ROOT, "plugin", "data");
const SERVICE = "https://danhmuchanhchinh.nso.gov.vn/DMDVHC.asmx";

const args = process.argv.slice(2);
const fromIdx = args.indexOf("--from");
const fromDir = fromIdx >= 0 ? args[fromIdx + 1] : null;
const dateArg = args.find((a, i) => /^\d{2}\/\d{2}\/\d{4}$/.test(a) && i !== fromIdx + 1);
const now = new Date();
const date = dateArg ?? `${String(now.getDate()).padStart(2, "0")}/${String(now.getMonth() + 1).padStart(2, "0")}/${now.getFullYear()}`;

/**
 * WooCommerce state key of each province (official 2-digit code → key). Short keys
 * kept stable across data updates: shipping zones and saved addresses use them.
 * A province code missing here stops the build (new province → add a key).
 */
const KEYS = {
  "01": "HN", "04": "CB", "08": "TQ", "11": "DB", "12": "LCH", "14": "SL", "15": "LCA",
  "19": "TNG", "20": "LS", "22": "QN", "24": "BN", "25": "PT", "31": "HP", "33": "HY",
  "37": "NB", "38": "TH", "40": "NA", "42": "HT", "44": "QT", "46": "HUE", "48": "DN",
  "51": "QNG", "52": "GL", "56": "KH", "66": "DLK", "68": "LD", "75": "DNA", "79": "HCM",
  "80": "TN", "82": "DT", "86": "VL", "91": "AG", "92": "CT", "96": "CM",
};

async function soap(method, params) {
  const body = `<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><${method} xmlns="http://tempuri.org/">${Object.entries(params)
    .map(([k, v]) => `<${k}>${v}</${k}>`)
    .join("")}</${method}></soap:Body></soap:Envelope>`;
  let last;
  for (let i = 0; i < 6; i++) {
    try {
      const res = await fetch(SERVICE, {
        method: "POST",
        headers: { "Content-Type": "text/xml; charset=utf-8", SOAPAction: `"http://tempuri.org/${method}"` },
        body,
        signal: AbortSignal.timeout(240_000),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      return await res.text();
    } catch (e) {
      last = e;
      console.log(`… ${method}: ${e.cause?.code ?? e.message}, thử lại (${i + 1}/6)`);
      await new Promise((r) => setTimeout(r, 8000));
    }
  }
  throw last;
}

const rows = (xml) =>
  [...xml.matchAll(/<TABLE [^>]*>([\s\S]*?)<\/TABLE>/g)].map((m) =>
    Object.fromEntries([...m[1].matchAll(/<(\w+)>([^<]*)<\/\1>/g)].map((x) => [x[1], clean(decode(x[2]))])),
  );
// The registry has stray line breaks / double spaces inside some names ("Phường \nHoàn Kiếm").
const clean = (s) => s.normalize("NFC").replace(/[\s ]+/g, " ").trim();
const decode = (s) =>
  s.replace(/&#(\d+);/g, (_, n) => String.fromCodePoint(+n)).replace(/&amp;/g, "&").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&apos;/g, "'");

let tinhXml, xaXml;
if (fromDir) {
  tinhXml = readFileSync(join(fromDir, "tinh.xml"), "utf8");
  xaXml = readFileSync(join(fromDir, "xa.xml"), "utf8");
  console.log(`Dùng dữ liệu đã lưu ở ${fromDir} (ngày truy vấn ${date})`);
} else {
  console.log(`Gọi ${SERVICE} — danh mục đến ngày ${date}…`);
  tinhXml = await soap("DanhMucTinh", { DenNgay: date });
  xaXml = await soap("DanhMucPhuongXa", { DenNgay: date, Tinh: "", TenTinh: "", QuanHuyen: "", TenQuanHuyen: "" });
  const dir = join(ROOT, "source", date.split("/").reverse().join("-"));
  mkdirSync(dir, { recursive: true });
  writeFileSync(join(dir, "tinh.xml"), tinhXml);
  writeFileSync(join(dir, "xa.xml"), xaXml);
  console.log(`Đã lưu phản hồi gốc ở ${dir}`);
}

const tinh = rows(tinhXml);
const xa = rows(xaXml);
const fail = (msg) => {
  console.error(`✖ ${msg} — không ghi dữ liệu.`);
  process.exit(1);
};

// --- provinces -------------------------------------------------------------
const provinces = tinh.map((r) => {
  const key = KEYS[r.MaTinh];
  if (!key) fail(`Tỉnh mới chưa có khoá: ${r.MaTinh} ${r.TenTinh} (thêm vào KEYS)`);
  const city = /^Thành phố/i.test(r.TenTinh);
  const plain = r.TenTinh.replace(/^(Thành phố|Tỉnh)\s+/i, "");
  return { code: r.MaTinh, key, name: r.TenTinh, short: city ? `TP. ${plain}` : plain, type: city ? "city" : "province" };
});
if (new Set(provinces.map((p) => p.code)).size !== provinces.length) fail("Mã tỉnh trùng");
// Centrally-run cities first, then provinces, each alphabetically (Vietnamese collation).
const coll = new Intl.Collator("vi");
const plainName = (p) => p.short.replace(/^TP\.\s*/, "");
provinces.sort((a, b) => (a.type === b.type ? coll.compare(plainName(a), plainName(b)) : a.type === "city" ? -1 : 1));

// --- wards -----------------------------------------------------------------
const byProvince = new Map(provinces.map((p) => [p.code, []]));
const types = {};
const fixes = [];
const TYPE = { "phường": "Phường", "xã": "Xã", "đặc khu": "Đặc khu" };
for (const r of xa) {
  const list = byProvince.get(r.MaTinh);
  if (!list) fail(`Xã ${r.MaPhuongXa} ${r.TenPhuongXa} thuộc tỉnh không có trong danh mục: ${r.MaTinh}`);
  // Typing slips in the registry: lower-case type ("xã Bắc Sơn"), or no type at all.
  const before = r.TenPhuongXa;
  const m = /^(phường|xã|đặc khu)\s+(.+)$/i.exec(before);
  r.TenPhuongXa = m ? `${TYPE[m[1].toLowerCase()]} ${m[2]}` : TYPE[String(r.LoaiHinh).toLowerCase()] ? `${TYPE[r.LoaiHinh.toLowerCase()]} ${before}` : before;
  if (r.TenPhuongXa !== before) fixes.push(`${r.MaPhuongXa}: "${before}" → "${r.TenPhuongXa}"`);
  if (!/^\d{5}$/.test(r.MaPhuongXa) || !/^(Phường|Xã|Đặc khu) \S/.test(r.TenPhuongXa)) fail(`Bản ghi xã không hợp lệ: ${JSON.stringify(r)}`);
  list.push([r.MaPhuongXa, r.TenPhuongXa]);
  types[r.LoaiHinh] = (types[r.LoaiHinh] ?? 0) + 1;
}
if (new Set(xa.map((r) => r.MaPhuongXa)).size !== xa.length) fail("Mã xã trùng");
const bare = (n) => n.replace(/^(Phường|Xã|Đặc khu)\s+/i, "");
for (const [code, list] of byProvince) {
  if (!list.length) fail(`Tỉnh ${code} không có xã nào`);
  list.sort((a, b) => coll.compare(bare(a[1]), bare(b[1])) || coll.compare(a[1], b[1]));
}
// Sanity bounds (34 / 3.321 at the time of writing; small changes are normal).
if (provinces.length < 30 || provinces.length > 40) fail(`Số tỉnh bất thường: ${provinces.length}`);
if (xa.length < 3000 || xa.length > 3600) fail(`Số xã bất thường: ${xa.length}`);

// --- write -----------------------------------------------------------------
mkdirSync(join(DATA, "wards"), { recursive: true });
// Empty the folder (not remove it: Windows refuses while a shell sits in it).
for (const f of readdirSync(join(DATA, "wards"))) rmSync(join(DATA, "wards", f), { force: true });
writeFileSync(join(DATA, "provinces.json"), JSON.stringify(provinces, null, 1) + "\n");
for (const [code, list] of byProvince) writeFileSync(join(DATA, "wards", `${code}.json`), JSON.stringify(list) + "\n");
const sha = (s) => createHash("sha256").update(s).digest("hex");
const meta = {
  source: "Hệ thống danh mục đơn vị hành chính — Cục Thống kê, Bộ Tài chính",
  source_url: "https://danhmuchanhchinh.nso.gov.vn/",
  service: SERVICE,
  legal_basis: "Quyết định 19/2025/QĐ-TTg (Bảng danh mục và mã số các đơn vị hành chính Việt Nam) và các nghị quyết điều chỉnh sau đó",
  as_of: date.split("/").reverse().join("-"),
  generated_at: new Date().toISOString(),
  provinces: provinces.length,
  wards: xa.length,
  ward_types: types,
  // Only spacing / capitalisation of the unit type was changed, never a name or code.
  normalised: fixes,
  sha256: { DanhMucTinh: sha(tinhXml), DanhMucPhuongXa: sha(xaXml) },
};
writeFileSync(join(DATA, "meta.json"), JSON.stringify(meta, null, 1) + "\n");
for (const f of fixes) console.log(`… chuẩn hoá ${f}`);
console.log(`✔ ${provinces.length} tỉnh/thành, ${xa.length} đơn vị cấp xã (${Object.entries(types).map(([k, v]) => `${v} ${k}`).join(", ")}) — đến ngày ${date}`);
