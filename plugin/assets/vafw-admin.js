/**
 * Freeday Vietnam Address — Settings → Vietnam Address: ward / commune look-up table.
 *
 * Config: window.vafwAdmin = { data: <data folder URL>, v: <cache key> } (added by class-vafw-admin.php).
 */
(function () {
  "use strict";
  var cfg = window.vafwAdmin;
  var p = document.getElementById("vafw-lookup-p");
  var q = document.getElementById("vafw-lookup-q");
  var out = document.getElementById("vafw-lookup-r");
  var n = document.getElementById("vafw-lookup-n");
  if (!cfg || !p || !q || !out || !n) return;
  var rows = [];
  function fold(s) {
    return String(s).normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/đ/g, "d").replace(/Đ/g, "D").toLowerCase();
  }
  function draw() {
    var t = fold(q.value.trim());
    var hit = rows.filter(function (r) { return !t || r[0].indexOf(t) === 0 || fold(r[1]).indexOf(t) >= 0; });
    n.textContent = hit.length + " / " + rows.length;
    out.textContent = "";
    hit.forEach(function (r) {
      var tr = document.createElement("tr");
      [r[0], r[1]].forEach(function (c) {
        var td = document.createElement("td");
        td.textContent = c;
        tr.appendChild(td);
      });
      out.appendChild(tr);
    });
  }
  function load() {
    fetch(cfg.data + "wards/" + p.value + ".json?v=" + encodeURIComponent(cfg.v), { credentials: "omit" })
      .then(function (r) { return r.json(); })
      .then(function (d) { rows = Array.isArray(d) ? d : []; draw(); })
      .catch(function () { rows = []; draw(); });
  }
  p.addEventListener("change", load);
  q.addEventListener("input", draw);
  load();
})();
