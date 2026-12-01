// `node tools/package.mjs` — checks versions + translations, then zips plugin/ into
// dist/freeday-vietnam-address-<version>.zip (folder "freeday-vietnam-address/" inside) for Plugins → Add New → Upload.
// No dependencies (minimal ZIP writer, deflate from node:zlib).
import { mkdirSync, readFileSync, readdirSync, statSync, writeFileSync } from "node:fs";
import { join, relative, sep } from "node:path";
import { fileURLToPath } from "node:url";
import { crc32, deflateRawSync } from "node:zlib";
import { spawnSync } from "node:child_process";

const ROOT = fileURLToPath(new URL("..", import.meta.url));
const PLUGIN = join(ROOT, "plugin");
const name = "freeday-vietnam-address";

const header = readFileSync(join(PLUGIN, `${name}.php`), "utf8");
const version = /Version:\s*([\d.]+)/.exec(header)?.[1];
const constVersion = /VAFW_VERSION',\s*'([\d.]+)'/.exec(header)?.[1];
const stable = /Stable tag:\s*([\d.]+)/.exec(readFileSync(join(PLUGIN, "readme.txt"), "utf8"))?.[1];
const pkg = JSON.parse(readFileSync(join(ROOT, "package.json"), "utf8")).version;
if (new Set([version, constVersion, stable, pkg]).size !== 1) {
  throw new Error(`Phiên bản lệch: header ${version}, VAFW_VERSION ${constVersion}, Stable tag ${stable}, package.json ${pkg}`);
}
if (!readFileSync(join(PLUGIN, "readme.txt"), "utf8").includes(`= ${version} =`)) throw new Error(`readme.txt thiếu changelog ${version}`);

const i18n = spawnSync(process.execPath, [join(ROOT, "tools", "i18n.mjs")], { stdio: "inherit" });
if (i18n.status !== 0) throw new Error("Thiếu bản dịch — sửa i18n/*.json rồi chạy lại");

const files = [];
(function walk(d) {
  for (const n of readdirSync(d).sort()) {
    const full = join(d, n);
    if (statSync(full).isDirectory()) walk(full);
    else files.push(full);
  }
})(PLUGIN);

const locals = [];
const centrals = [];
let offset = 0;
for (const full of files) {
  const fname = Buffer.from(`${name}/` + relative(PLUGIN, full).split(sep).join("/"), "utf8");
  const data = readFileSync(full);
  const comp = deflateRawSync(data, { level: 9 });
  const crc = crc32(data) >>> 0;
  const local = Buffer.alloc(30);
  local.writeUInt32LE(0x04034b50, 0); local.writeUInt16LE(20, 4); local.writeUInt16LE(0x0800, 6);
  local.writeUInt16LE(8, 8); local.writeUInt32LE(crc, 14); local.writeUInt32LE(comp.length, 18);
  local.writeUInt32LE(data.length, 22); local.writeUInt16LE(fname.length, 26);
  const central = Buffer.alloc(46);
  central.writeUInt32LE(0x02014b50, 0); central.writeUInt16LE(20, 4); central.writeUInt16LE(20, 6);
  central.writeUInt16LE(0x0800, 8); central.writeUInt16LE(8, 10); central.writeUInt32LE(crc, 16);
  central.writeUInt32LE(comp.length, 20); central.writeUInt32LE(data.length, 24);
  central.writeUInt16LE(fname.length, 28); central.writeUInt32LE(offset, 42);
  locals.push(local, fname, comp);
  centrals.push(central, fname);
  offset += 30 + fname.length + comp.length;
}
const cd = Buffer.concat(centrals);
const end = Buffer.alloc(22);
end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(files.length, 8); end.writeUInt16LE(files.length, 10);
end.writeUInt32LE(cd.length, 12); end.writeUInt32LE(offset, 16);
mkdirSync(join(ROOT, "dist"), { recursive: true });
const out = join(ROOT, "dist", `${name}-${version}.zip`);
writeFileSync(out, Buffer.concat([...locals, cd, end]));
console.log(`${relative(ROOT, out)} — ${files.length} files, ${statSync(out).size} bytes`);
