/**
 * Freeday Vietnam Address — ward / commune picker.
 *
 * WooCommerce (when this plugin handles its address fields, cfg.woo): the "city" input of
 * the block checkout / cart (#billing-city, #shipping-city…) and of classic forms
 * (#billing_city, #shipping_city, #calc_shipping_city). WooCommerce's own input stays;
 * a searchable list opens under it and the chosen name is written back the way React
 * expects (native setter + input event). The server checks the ward again.
 *
 * Any other form (load with vafw_enqueue_picker()):
 *   <input data-vafw-ward data-vafw-province="#province" [data-vafw-country="#country"] [data-vafw-code="#ward-code"]>
 *   The province element holds a key (HCM) or an official code (79); data-vafw-code receives the 5-digit code.
 *   JS: window.vafw.attach(input, { province, country, code }) — elements or CSS selectors.
 *
 * Data: <data>/wards/<official province code>.json = [[code, "Phường …"], …].
 */
(function () {
  "use strict";
  var cfg = window.vafwConfig;
  if (!cfg || !cfg.provinces) return;
  var T = cfg.i18n || {};
  var BY_CODE = {};
  Object.keys(cfg.provinces).forEach(function (k) { BY_CODE[cfg.provinces[k]] = k; });

  // WooCommerce field triplets: [country, state, city] ids (blocks use "-", classic "_").
  var GROUPS = [
    ["shipping-country", "shipping-state", "shipping-city"],
    ["billing-country", "billing-state", "billing-city"],
    ["shipping_country", "shipping_state", "shipping_city"],
    ["billing_country", "billing_state", "billing_city"],
    ["calc_shipping_country", "calc_shipping_state", "calc_shipping_city"],
  ];
  var MAX = 80;

  /** Province key ("HCM") or official code ("79") → official code, else "". */
  function provinceCode(v) {
    v = String(v || "").trim();
    return cfg.provinces[v.toUpperCase()] || (BY_CODE[v] ? v : "");
  }

  // ---- data ---------------------------------------------------------------
  var cache = {};
  function wards(code) {
    if (!cache[code]) {
      cache[code] = fetch(cfg.data + "wards/" + code + ".json?v=" + encodeURIComponent(cfg.v), { credentials: "omit" })
        .then(function (r) {
          if (!r.ok) throw new Error("HTTP " + r.status);
          return r.json();
        })
        .then(function (rows) {
          return rows.map(function (r) {
            var n = norm(r[1]);
            return { code: r[0], name: r[1], n: n, b: bare(n), f: fold(n), fb: fold(bare(n)) };
          });
        })
        .catch(function () {
          delete cache[code];
          return [];
        });
    }
    return cache[code];
  }
  function norm(s) {
    return String(s || "").normalize("NFC").toLowerCase().replace(/\s+/g, " ").trim();
  }
  function bare(s) {
    return s.replace(/^(phường|xã|đặc khu|p\.|x\.)\s*/, "").trim();
  }
  function fold(s) {
    return s.normalize("NFD").replace(/[̀-ͯ]/g, "").replace(/đ/g, "d");
  }
  /** Same order of matches as VAFW_Data::find_ward(): a looser one only when unique. */
  function find(list, text) {
    var t = norm(text);
    if (!t) return null;
    var tests = [
      function (w) { return w.n === t; },
      function (w) { return w.b === bare(t); },
      function (w) { return w.f === fold(t); },
      function (w) { return w.fb === fold(bare(t)); },
    ];
    for (var i = 0; i < tests.length; i++) {
      var hits = list.filter(tests[i]);
      if (hits.length === 1) return hits[0];
      if (hits.length > 1) return null;
    }
    return null;
  }
  function filter(list, text) {
    var q = fold(bare(norm(text)));
    if (!q) return list.slice(0, MAX);
    var starts = [], has = [];
    list.forEach(function (w) {
      var i = w.fb.indexOf(q);
      if (i === 0) starts.push(w);
      else if (i > 0 || w.f.indexOf(q) >= 0) has.push(w);
    });
    return starts.concat(has).slice(0, MAX);
  }

  // ---- React-safe value write ----------------------------------------------
  var setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, "value").set;
  function writeValue(input, value) {
    if (!input || input.value === value) return;
    setter.call(input, value);
    input.dispatchEvent(new Event("input", { bubbles: true }));
    input.dispatchEvent(new Event("change", { bubbles: true }));
    if (window.jQuery) window.jQuery(input).trigger("change");
  }

  // ---- one picker per ward input ------------------------------------------
  // spec: { country(), state(), input(), code() → element or null; block: validation key or ""; generic }
  var uid = 0;
  function Picker(spec) {
    this.spec = spec;
    this.id = "vafw-list-" + ++uid;
    this.list = [];
    this.items = [];
    this.active = -1;
    this.code = "";
    this.on = false;
  }

  Picker.prototype.bind = function (input) {
    var self = this;
    this.input = input;
    input.setAttribute("data-vafw", "1");
    input.addEventListener("focus", function () { self.refresh().then(function () { self.open(); }); });
    input.addEventListener("input", function () {
      if (self.writing) return;
      self.clearHint();
      self.setCode("");
      self.open();
    });
    input.addEventListener("keydown", function (e) { self.key(e); });
    input.addEventListener("blur", function () {
      setTimeout(function () { self.close(); self.settle(); }, 150);
    });
  };

  /** Input that receives the 5-digit code (generic forms). */
  Picker.prototype.setCode = function (value) {
    var el = this.spec.code && this.spec.code();
    if (el && el.value !== value) {
      el.value = value;
      el.dispatchEvent(new Event("change", { bubbles: true }));
    }
  };

  /** Country / province changed (or first look): load that province's list. */
  Picker.prototype.refresh = function () {
    var self = this;
    var country = this.spec.country(), state = this.spec.state(), input = this.input;
    var isVN = country ? country.value === "VN" : this.spec.generic || (!!state && !!provinceCode(state.value));
    var code = isVN && state ? provinceCode(state.value) : "";
    if (!isVN) {
      if (this.on) this.disable();
      return Promise.resolve();
    }
    this.enable();
    if (code === this.code) return this.loading || Promise.resolve();
    var changed = !!this.code;
    this.code = code;
    this.list = [];
    if (!code) return Promise.resolve();
    this.loading = wards(code).then(function (list) {
      if (self.code !== code) return;
      self.list = list;
      self.loading = null;
      // Province changed: a ward of the old one no longer fits.
      if (changed && input.value && !find(list, input.value)) {
        writeValue(input, "");
        self.setCode("");
      }
      if (document.activeElement === input) self.open();
      // A saved address from before (e.g. an old district "Quận 1"): say so right away.
      else self.settle();
    });
    return this.loading;
  };

  Picker.prototype.enable = function () {
    if (this.on) return;
    this.on = true;
    var i = this.input;
    this.oldAuto = i.getAttribute("autocomplete");
    i.setAttribute("autocomplete", "off");
    i.setAttribute("role", "combobox");
    i.setAttribute("aria-autocomplete", "list");
    i.setAttribute("aria-controls", this.id);
    i.setAttribute("aria-expanded", "false");
  };

  Picker.prototype.disable = function () {
    this.on = false;
    this.code = "";
    this.close();
    this.clearHint();
    var i = this.input;
    if (this.oldAuto) i.setAttribute("autocomplete", this.oldAuto);
    ["role", "aria-autocomplete", "aria-controls", "aria-expanded", "aria-activedescendant"].forEach(function (a) { i.removeAttribute(a); });
  };

  Picker.prototype.box = function () {
    if (!this.ul) {
      var ul = document.createElement("ul");
      ul.id = this.id;
      ul.className = "vafw-list";
      ul.setAttribute("role", "listbox");
      ul.setAttribute("aria-label", T.list || "");
      ul.hidden = true;
      var self = this;
      // mousedown (not click): runs before the input's blur.
      ul.addEventListener("mousedown", function (e) {
        var li = e.target.closest("li[data-i]");
        e.preventDefault();
        if (li) self.choose(+li.getAttribute("data-i"));
      });
      document.body.appendChild(ul);
      this.ul = ul;
    }
    return this.ul;
  };

  Picker.prototype.open = function () {
    if (!this.on || document.activeElement !== this.input) return;
    var ul = this.box();
    var msg = "";
    if (!this.code) msg = T.state;
    else if (this.loading) msg = T.loading;
    this.items = msg ? [] : filter(this.list, this.input.value === (find(this.list, this.input.value) || {}).name ? "" : this.input.value);
    if (!msg && !this.items.length) msg = T.none;
    var html = "";
    if (msg) html = '<li class="vafw-msg" aria-disabled="true">' + esc(msg) + "</li>";
    else {
      var cur = norm(this.input.value);
      html = this.items.map(function (w, i) {
        return '<li role="option" id="' + this.id + "-" + i + '" data-i="' + i + '" aria-selected="' + (w.n === cur) + '">' + esc(w.name) + "</li>";
      }, this).join("");
    }
    ul.innerHTML = html;
    this.active = -1;
    this.place();
    ul.hidden = false;
    this.input.setAttribute("aria-expanded", "true");
  };

  Picker.prototype.place = function () {
    if (!this.ul) return;
    var r = this.input.getBoundingClientRect();
    var below = window.innerHeight - r.bottom;
    var s = this.ul.style;
    s.left = r.left + "px";
    s.width = r.width + "px";
    if (below < 220 && r.top > below) {
      s.top = "auto";
      s.bottom = window.innerHeight - r.top + 4 + "px";
      s.maxHeight = Math.min(320, r.top - 12) + "px";
    } else {
      s.bottom = "auto";
      s.top = r.bottom + 4 + "px";
      s.maxHeight = Math.min(320, below - 12) + "px";
    }
  };

  Picker.prototype.close = function () {
    if (this.ul) this.ul.hidden = true;
    if (this.input) {
      this.input.setAttribute("aria-expanded", "false");
      this.input.removeAttribute("aria-activedescendant");
    }
  };

  Picker.prototype.move = function (d) {
    if (!this.items.length) return;
    this.active = (this.active + d + this.items.length) % this.items.length;
    var self = this;
    [].forEach.call(this.ul.querySelectorAll("li[data-i]"), function (li, i) {
      li.classList.toggle("is-active", i === self.active);
      if (i === self.active) li.scrollIntoView({ block: "nearest" });
    });
    this.input.setAttribute("aria-activedescendant", this.id + "-" + this.active);
  };

  Picker.prototype.key = function (e) {
    if (!this.on) return;
    var openNow = this.ul && !this.ul.hidden;
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      if (!openNow) this.open();
      this.move(e.key === "ArrowDown" ? 1 : -1);
      e.preventDefault();
    } else if (e.key === "Enter" && openNow && this.active >= 0) {
      this.choose(this.active);
      e.preventDefault();
    } else if (e.key === "Escape" && openNow) {
      this.close();
      e.preventDefault();
    }
  };

  Picker.prototype.choose = function (i) {
    var w = this.items[i];
    if (!w) return;
    this.writing = true;
    writeValue(this.input, w.name);
    this.writing = false;
    this.setCode(w.code);
    this.clearHint();
    this.close();
  };

  /** On leaving the field: complete a unique match, else say a ward must be picked. */
  Picker.prototype.settle = function () {
    if (!this.on || !this.code || this.loading || !this.input.value.trim()) return;
    var w = find(this.list, this.input.value);
    if (w) {
      if (w.name !== this.input.value) {
        this.writing = true;
        writeValue(this.input, w.name);
        this.writing = false;
      }
      this.setCode(w.code);
      this.clearHint();
    } else {
      this.setCode("");
      this.hint(T.pick);
    }
  };

  /** Block checkout: WooCommerce's own validation store (error under the field, blocks "Place order"). */
  Picker.prototype.blockKey = function () {
    var d = window.wp && window.wp.data;
    if (!this.spec.block || !d || !d.select || !d.select("wc/store/validation")) return "";
    return this.spec.block;
  };

  Picker.prototype.hint = function (text) {
    var key = this.blockKey();
    if (key) {
      var err = {};
      err[key] = { message: text, hidden: false };
      window.wp.data.dispatch("wc/store/validation").setValidationErrors(err);
      this.blockErr = key;
      return;
    }
    var wrap = this.input.parentNode;
    var p = wrap.querySelector(".vafw-hint");
    if (!p) {
      p = document.createElement("p");
      p.className = "vafw-hint";
      p.id = this.id + "-hint";
      p.setAttribute("role", "alert");
      wrap.appendChild(p);
    }
    p.textContent = text;
    this.input.setAttribute("aria-describedby", p.id);
    this.input.setAttribute("aria-invalid", "true");
    this.input.classList.add("vafw-invalid");
  };

  Picker.prototype.clearHint = function () {
    if (this.blockErr) {
      window.wp.data.dispatch("wc/store/validation").clearValidationError(this.blockErr);
      this.blockErr = "";
    }
    var p = this.input && this.input.parentNode && this.input.parentNode.querySelector(".vafw-hint");
    if (p) p.remove();
    if (this.input) {
      this.input.classList.remove("vafw-invalid");
      this.input.removeAttribute("aria-invalid");
      if (this.input.getAttribute("aria-describedby") === this.id + "-hint") this.input.removeAttribute("aria-describedby");
    }
  };

  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; });
  }

  // ---- wiring ---------------------------------------------------------------
  function byId(id) {
    return function () { return document.getElementById(id); };
  }
  /** Element, CSS selector (looked up in the input's form first, then the page) or nothing. */
  function resolver(input, ref) {
    if (!ref) return function () { return null; };
    if (typeof ref !== "string") return function () { return ref; };
    return function () { return (input.form && input.form.querySelector(ref)) || document.querySelector(ref); };
  }

  var woo = !cfg.woo ? [] : GROUPS.map(function (g) {
    return new Picker({
      country: byId(g[0]),
      state: byId(g[1]),
      input: byId(g[2]),
      code: null,
      block: g[2].indexOf("-") >= 0 ? g[2].replace("-", "_") : "",
    });
  });
  var generic = [];

  function attach(input, opts) {
    if (!input || input.tagName !== "INPUT") return null;
    if (input.vafwPicker) return input.vafwPicker;
    opts = opts || {};
    var p = new Picker({
      country: resolver(input, opts.country),
      state: resolver(input, opts.province),
      input: function () { return input; },
      code: resolver(input, opts.code),
      block: "",
      generic: true,
    });
    input.vafwPicker = p;
    generic.push(p);
    sync(p, input);
    return p;
  }

  function sync(p, input) {
    if (!input || input.tagName !== "INPUT") return;
    if (p.input !== input || !input.hasAttribute("data-vafw")) {
      p.on = false;
      p.code = "";
      p.bind(input);
    }
    p.refresh();
  }

  function scan() {
    woo.forEach(function (p) {
      var input = p.spec.input();
      if (input && !input.hasAttribute("data-vafw-ward")) sync(p, input);
    });
    [].forEach.call(document.querySelectorAll("input[data-vafw-ward]"), function (input) {
      if (!input.vafwPicker) {
        attach(input, {
          province: input.getAttribute("data-vafw-province"),
          country: input.getAttribute("data-vafw-country"),
          code: input.getAttribute("data-vafw-code"),
        });
      }
    });
    generic.forEach(function (p) {
      if (document.contains(p.input)) p.refresh();
    });
  }

  var timer;
  function soon() {
    clearTimeout(timer);
    timer = setTimeout(scan, 60);
  }
  function all() {
    return woo.concat(generic);
  }

  /** Public API (window.vafw) for other plugins and themes. */
  window.vafw = {
    attach: attach,
    /** Wards of a province (key or code): Promise of [{ code, name }]. */
    wards: function (province) {
      var code = provinceCode(province);
      return code ? wards(code).then(function (l) { return l.map(function (w) { return { code: w.code, name: w.name }; }); }) : Promise.resolve([]);
    },
    /** Official ward for what was typed: Promise of { code, name } or null (same rules as the server). */
    find: function (province, text) {
      var code = provinceCode(province);
      return code ? wards(code).then(function (l) { var w = find(l, text); return w ? { code: w.code, name: w.name } : null; }) : Promise.resolve(null);
    },
    rescan: scan,
  };

  new MutationObserver(soon).observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener("change", soon, true);
  if (window.jQuery) window.jQuery(document.body).on("change country_to_state_changed updated_checkout updated_shipping_method", soon);
  window.addEventListener("resize", function () { all().forEach(function (p) { if (p.ul && !p.ul.hidden) p.place(); }); });
  window.addEventListener("scroll", function () { all().forEach(function (p) { if (p.ul && !p.ul.hidden) p.place(); }); }, true);
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", scan);
  else scan();
})();
