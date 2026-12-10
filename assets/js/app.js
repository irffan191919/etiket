/* eTiket front-end behaviour: no framework, progressive enhancement only. */
(function () {
  'use strict';

  var base = (document.querySelector('meta[name="app-base"]') || {}).content || '';
  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var esc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (m) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
    });
  };

  /* ---------- Top bar: notifications + global search ---------- */
  var bell = $('#notif-bell'), notifPanel = $('#notif-panel');
  var gsearch = $('#global-search'), gresults = $('#global-search-results');

  function closeDropdowns() {
    if (notifPanel) notifPanel.hidden = true;
    if (gresults) gresults.hidden = true;
  }
  if (bell) {
    bell.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !notifPanel.hidden;
      closeDropdowns();
      notifPanel.hidden = open;
    });
    notifPanel.addEventListener('click', function (e) { e.stopPropagation(); });
  }
  if (gsearch) {
    var timer = null;
    gsearch.addEventListener('click', function (e) { e.stopPropagation(); if (gresults.innerHTML) gresults.hidden = false; });
    gsearch.addEventListener('input', function () {
      clearTimeout(timer);
      var q = gsearch.value.trim();
      if (!q) { gresults.hidden = true; gresults.innerHTML = ''; return; }
      timer = setTimeout(function () {
        fetch(base + '/api/search.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var html = '', L = gresults.dataset;
            if (data.tickets && data.tickets.length) {
              html += '<div class="dropdown-group">' + esc(L.l10nTickets || 'Tickets') + '</div>';
              data.tickets.forEach(function (t) {
                html += '<a class="dropdown-item" href="' + esc(t.url) + '">' + esc(t.id) + ' — ' + esc(t.module) +
                        '<div class="sub">' + esc(t.status) + ' · ' + esc(t.submitted_by) + '</div></a>';
              });
            }
            if (data.people && data.people.length) {
              html += '<div class="dropdown-group bordered">' + esc(L.l10nPeople || 'People') + '</div>';
              data.people.forEach(function (p) {
                html += '<div class="dropdown-item">' + esc(p.name) + '<div class="sub">' + esc(p.role) + ' · ' + esc(p.department) + '</div></div>';
              });
            }
            if (!html) html = '<div class="dropdown-empty">' + esc(L.l10nNone || 'No matches found.') + '</div>';
            gresults.innerHTML = html;
            if (notifPanel) notifPanel.hidden = true;
            gresults.hidden = false;
          })
          .catch(function () { gresults.innerHTML = '<div class="dropdown-empty">' + esc(gresults.dataset.l10nError || 'Search is unavailable right now.') + '</div>'; gresults.hidden = false; });
      }, 180);
    });
    gresults.addEventListener('click', function (e) { e.stopPropagation(); });
  }
  document.addEventListener('click', closeDropdowns);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeDropdowns(); closeAllModals(); } });

  /* ---------- Modals ---------- */
  function openModal(el) { if (el) { el.hidden = false; var f = el.querySelector('input:not([type=hidden]):not([disabled]), select, textarea, button'); if (f) f.focus(); } }
  function closeModal(el) { if (el) el.hidden = true; }
  function closeAllModals() { $$('.modal-overlay').forEach(closeModal); }

  $$('[data-modal-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = $('#' + btn.getAttribute('data-modal-open'));
      if (!target) return;
      fillFormFromDataset(target, btn);
      openModal(target);
    });
  });
  $$('.modal-overlay').forEach(function (ov) {
    ov.addEventListener('click', function (e) { if (e.target === ov) closeModal(ov); });
    $$('[data-modal-close]', ov).forEach(function (b) { b.addEventListener('click', function () { closeModal(ov); }); });
  });

  /* Account modal: buttons carry data-field-* attributes that prefill the form. */
  function fillFormFromDataset(modal, btn) {
    var form = modal.querySelector('form');
    if (!form) return;
    var ds = btn.dataset;
    var mode = ds.mode || 'create';
    form.reset();
    $$('[name]', form).forEach(function (input) {
      if (input.type === 'hidden' && input.name === '_token') return;
      if (input.type === 'checkbox' || input.type === 'radio') return;   // their value is fixed; only "checked" changes, handled below
      var key = 'field' + input.name.charAt(0).toUpperCase() + input.name.slice(1).replace(/_([a-z])/g, function (m, c) { return c.toUpperCase(); });
      if (ds[key] !== undefined) input.value = ds[key];
      else if (input.tagName !== 'SELECT' && input.type !== 'hidden' && !input.disabled) input.value = '';
    });
    var action = form.querySelector('input[name="action"]');
    if (action && ds.fieldAction === undefined) action.value = mode === 'edit' ? 'update' : 'create';
    var title = modal.querySelector('[data-modal-title]');
    if (title) title.textContent = mode === 'edit' ? (ds.titleEdit || 'Edit account') : (ds.titleCreate || 'Add account');
    var submit = modal.querySelector('[data-modal-submit]');
    if (submit && (ds.submitEdit || ds.submitCreate)) submit.textContent = mode === 'edit' ? (ds.submitEdit || submit.textContent) : (ds.submitCreate || submit.textContent);
    // Assignment-rule modal: (re)populate the assignee list for the chosen department.
    var deptSel = form.querySelector('select[name="department_id"]');
    var assigneeSel = form.querySelector('select[name="assignee_id"]');
    if (deptSel && assigneeSel) {
      var fill = function () {
        var staff = (window.STAFF_BY_DEPT || {})[deptSel.value] || [];
        assigneeSel.innerHTML = '';
        var first = document.createElement('option'); first.value = ''; first.textContent = assigneeSel.dataset.l10nChoose || 'Choose staff...';
        assigneeSel.appendChild(first);
        staff.forEach(function (s) {
          var o = document.createElement('option'); o.value = s.id;
          o.textContent = s.name + (s.role === 'admin' ? ' (' + (assigneeSel.dataset.l10nAdmin || 'Admin') + ')' : '');
          assigneeSel.appendChild(o);
        });
      };
      if (!deptSel.dataset.bound) { deptSel.addEventListener('change', fill); deptSel.dataset.bound = '1'; }
      fill();
    }
    var email = form.querySelector('input[name="email"]');
    if (email) email.readOnly = (mode === 'edit');
    // PIC accounts: tick the systems they handle.
    var sysBoxes = $$('input[name="systems[]"]', form);
    if (sysBoxes.length) {
      var picked = (ds.systems || '').split(',').filter(Boolean);
      sysBoxes.forEach(function (b) { b.checked = picked.indexOf(b.value) !== -1; });
    }
    $$('[data-only-create]', modal).forEach(function (el) { el.hidden = (mode === 'edit'); });
    // Add: choose an existing person first; Edit: the typed fields, as before.
    if (form.querySelector('[data-staff-pick]')) setStaffMode(form, mode === 'edit' ? 'manual' : 'pick');
  }

  /* ---------- Confirm dialogs (forms with data-confirm) ---------- */
  var confirmModal = $('#confirm-modal');
  if (confirmModal) {
    var pending = null;
    $$('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (form.dataset.confirmed === '1') return;
        e.preventDefault();
        if (e.submitter && e.submitter.name) {
          var carry = form.querySelector('input[data-submitter]');
          if (!carry) { carry = document.createElement('input'); carry.type = 'hidden'; carry.setAttribute('data-submitter', '1'); form.appendChild(carry); }
          carry.name = e.submitter.name; carry.value = e.submitter.value;
        }
        pending = form;
        $('#confirm-message').textContent = form.getAttribute('data-confirm');
        openModal(confirmModal);
      });
    });
    $('#confirm-ok').addEventListener('click', function () {
      if (pending) { pending.dataset.confirmed = '1'; pending.submit(); }
      closeModal(confirmModal);
    });
  }

  /* ---------- Submit ticket: priority segmented control + dropzone ---------- */
  var prow = $('#priority-row');
  if (prow) {
    var paint = function () {
      $$('.priority-opt', prow).forEach(function (opt) {
        var input = opt.querySelector('input');
        opt.className = 'priority-opt' + (input.checked ? ' sel-' + input.value.toLowerCase() : '');
      });
    };
    $$('input', prow).forEach(function (i) { i.addEventListener('change', paint); });
    paint();
  }
  /* Drop zones: click to choose, drag-and-drop, and (for the screenshot) paste from the clipboard. */
  var bindDropzone = function (dz) {
    var fileInput = dz.querySelector('input[type=file]');
    var nameEl = dz.querySelector('.file-name');
    var showName = function (label) { nameEl.textContent = label || (fileInput.files.length ? fileInput.files[0].name : ''); };
    dz.addEventListener('click', function (e) { if (e.target.tagName !== 'INPUT') fileInput.click(); });
    fileInput.addEventListener('change', function () { showName(); });
    ['dragenter', 'dragover'].forEach(function (ev) { dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { dz.addEventListener(ev, function (e) { e.preventDefault(); dz.classList.remove('drag'); }); });
    dz.addEventListener('drop', function (e) {
      if (e.dataTransfer && e.dataTransfer.files.length) { fileInput.files = e.dataTransfer.files; showName(); }
    });
    return { input: fileInput, showName: showName };
  };
  var shotZone = $('#dropzone') ? bindDropzone($('#dropzone')) : null;
  if ($('#dropzone-file')) bindDropzone($('#dropzone-file'));
  // The PIC's "screenshot of the fix" on the ticket page takes a pasted image the same way.
  var pasteBox = $('#dropzone') || $('#dropzone-fix');
  if (!shotZone && pasteBox) shotZone = bindDropzone(pasteBox);
  if (shotZone) {
    // Ctrl+V anywhere on the form drops a copied screenshot straight into the screenshot field.
    document.addEventListener('paste', function (e) {
      var items = (e.clipboardData || {}).items || [];
      for (var i = 0; i < items.length; i++) {
        if (items[i].kind === 'file' && /^image\/(png|jpeg|webp)$/.test(items[i].type)) {
          var file = items[i].getAsFile();
          var dt = new DataTransfer();
          dt.items.add(new File([file], 'screenshot-' + Date.now() + (items[i].type === 'image/png' ? '.png' : items[i].type === 'image/webp' ? '.webp' : '.jpg'), { type: items[i].type }));
          shotZone.input.files = dt.files;
          shotZone.showName(pasteBox.dataset.l10nPasted || 'Screenshot pasted from clipboard');
          e.preventDefault();
          return;
        }
      }
    });
  }

  /* Submit ticket: after the system is chosen, the cursor moves on to "where in the system". */
  var sysSel = $('#f-system'), modInput = $('#f-module'), sysNote = $('#sys-note');
  if (sysSel && modInput) {
    sysSel.addEventListener('change', function () {
      // The system's note (who really runs it) appears under the box as soon as it is chosen.
      if (sysNote) {
        var opt = null;
        $$('.pick[data-for="f-system"] .pick-opt').forEach(function (o) { if (o.dataset.value === sysSel.value) opt = o; });
        if (opt && opt.dataset.note) {
          sysNote.className = 'sys-note ' + (opt.dataset.kind || 'internal');
          sysNote.querySelector('.sys-tag').className = 'sys-tag ' + (opt.dataset.kind || 'internal');
          sysNote.querySelector('.sys-tag').textContent = opt.dataset.kindLabel || '';
          sysNote.querySelector('.sys-tag').hidden = opt.dataset.kind !== 'external';   // only "Agensi luar" matters to a submitter
          sysNote.querySelector('.sys-note-text').textContent = opt.dataset.note;
          sysNote.hidden = false;
        } else { sysNote.hidden = true; }
      }
      // Fill the module dropdown with the chosen system's modules.
      if (modInput.tagName === 'SELECT') {
        var mods = (window.MODULES_BY_SYSTEM || {})[sysSel.value] || [];
        modInput.innerHTML = '';
        var ph = document.createElement('option');
        ph.value = '';
        ph.textContent = mods.length ? modInput.dataset.placeholder : modInput.dataset.placeholderEmpty;
        modInput.appendChild(ph);
        mods.forEach(function (name) {
          var o = document.createElement('option');
          o.value = name; o.textContent = name;
          modInput.appendChild(o);
        });
        modInput.disabled = !mods.length;
        modInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
      if (sysSel.value) setTimeout(function () { modInput.focus(); }, 0);
    });

    // Third level: when the chosen module has sub-modules, show and require the sub-module dropdown.
    var subSel = $('#f-submodule'), subField = $('#f-submodule-field');
    if (subSel && subField && modInput.tagName === 'SELECT') {
      modInput.addEventListener('change', function () {
        var subs = (window.SUBMODULES_BY_MODULE || {})[sysSel.value + '|' + modInput.value] || [];
        var keep = subSel.value;
        subSel.innerHTML = '';
        var ph = document.createElement('option');
        ph.value = ''; ph.textContent = subSel.dataset.placeholder;
        subSel.appendChild(ph);
        subs.forEach(function (name) {
          var o = document.createElement('option');
          o.value = name; o.textContent = name;
          if (name === keep) o.selected = true;
          subSel.appendChild(o);
        });
        subField.hidden = !subs.length;
        subSel.disabled = !subs.length;
        subSel.required = !!subs.length;
        if (subs.length && document.activeElement === modInput) setTimeout(function () { subSel.focus(); }, 0);
      });
    }
  }

  /* ---------- Submit ticket: live duplicate hint ---------- */
  var dupHint = $('#dup-hint');
  if (dupHint) {
    var descEl = $('#f-desc'), modEl = $('#f-module'), sysEl = $('#f-system'), dupTimer = null, lastKey = '';
    var L = dupHint.dataset;
    var check = function () {
      var text = (descEl.value || '').trim(), mod = (modEl.value || '').trim(), sys = (sysEl ? sysEl.value : '').trim();
      var key = sys + '|' + mod + '|' + text;
      if (key === lastKey) return;
      lastKey = key;
      if (text.length < 15 && !(sys && mod)) { dupHint.hidden = true; return; }
      fetch(L.url + '?system=' + encodeURIComponent(sys) + '&module=' + encodeURIComponent(mod) + '&text=' + encodeURIComponent(text), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d.matches || !d.matches.length) { dupHint.hidden = true; return; }
          var html = '<div class="ai-title">' + esc(L.l10nTitle) + '</div><div class="ai-reason">' + esc(L.l10nIntro) + '</div><ul class="dup-list">';
          d.matches.forEach(function (m) {
            html += '<li><strong>' + esc(m.reference) + '</strong> · ' + esc(m.module) + ' · ' + esc(m.status) + ' · ' + esc(L.l10nBy) + ' ' + esc(m.submitted_by) + ' · ' + esc(m.date) +
                    (m.url ? ' · <a href="' + esc(m.url) + '">' + esc(L.l10nView) + '</a>' : '') + '</li>';
          });
          dupHint.innerHTML = html + '</ul>';
          dupHint.hidden = false;
        })
        .catch(function () { dupHint.hidden = true; });
    };
    var schedule = function () { clearTimeout(dupTimer); dupTimer = setTimeout(check, 700); };
    descEl.addEventListener('input', schedule);
    modEl.addEventListener('change', schedule);
    if (sysEl) sysEl.addEventListener('change', schedule);
  }

  /* ---------- Boxed pickers: a hidden <select> driven by a styled menu (ticket page, account modal) ---------- */
  $$('.pick').forEach(function (pick) {
    var native = document.getElementById(pick.dataset.for);
    var btn = pick.querySelector('.pick-btn'), menu = pick.querySelector('.pick-menu');
    var label = btn.querySelector('.pick-label'), sub = btn.querySelector('.pick-sub');
    if (!native || !btn || !menu) return;
    var search = menu.querySelector('.pick-search'), empty = menu.querySelector('.pick-empty');
    var close = function () { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); pick.classList.remove('open'); };
    // Type to narrow the list; a group heading disappears when none of its people match.
    var filter = function () {
      var q = search ? search.value.trim().toLowerCase() : '', any = false, group = null, groupHas = false;
      Array.prototype.forEach.call(menu.children, function (el) {
        if (el.classList.contains('pick-group')) { if (group) group.hidden = !groupHas; group = el; groupHas = false; return; }
        if (!el.classList.contains('pick-opt')) return;
        var hay = (el.dataset.search || el.textContent).toLowerCase();
        var show = q === '' || hay.indexOf(q) !== -1;
        el.hidden = !show; if (show) { any = true; groupHas = true; }
      });
      if (group) group.hidden = !groupHas;
      if (empty) empty.hidden = any;
    };
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var opening = menu.hidden;
      $$('.pick.open').forEach(function (other) { if (other !== pick) { other.querySelector('.pick-menu').hidden = true; other.classList.remove('open'); } });
      menu.hidden = !opening; pick.classList.toggle('open', opening); btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
      if (opening && search) { search.value = ''; filter(); setTimeout(function () { search.focus(); }, 0); }
    });
    if (search) { search.addEventListener('input', filter); search.addEventListener('click', function (e) { e.stopPropagation(); }); }
    var choose = function (opt) {
      native.value = opt.dataset.value;
      $$('.pick-opt', menu).forEach(function (o) { o.classList.toggle('selected', o === opt); });
      label.textContent = opt.dataset.label; label.classList.toggle('placeholder', opt.dataset.value === '0' || opt.dataset.value === '');
      if (sub) { sub.textContent = opt.dataset.sub || ''; sub.hidden = !opt.dataset.sub; }
      else if (opt.dataset.sub) { sub = document.createElement('span'); sub.className = 'pick-sub'; sub.textContent = opt.dataset.sub; btn.insertBefore(sub, btn.querySelector('.pick-chev')); }
      close();
      native.dispatchEvent(new Event('change', { bubbles: true }));
    };
    $$('.pick-opt', menu).forEach(function (opt) { opt.addEventListener('click', function () { choose(opt); }); });
    // Reset from outside (the account modal reopens with nothing chosen).
    pick.reset = function () {
      native.value = native.querySelector('option[value="0"]') ? '0' : '';
      $$('.pick-opt', menu).forEach(function (o) { o.classList.remove('selected'); });
      label.textContent = label.dataset.placeholder || label.textContent; label.classList.add('placeholder');
      if (sub) { sub.textContent = ''; sub.hidden = true; }
      close();
    };
    label.dataset.placeholder = label.textContent;
    if (pick.dataset.pickRequired && native.form) {
      var errBox = pick.parentNode.querySelector('[data-pick-error]');
      native.form.addEventListener('submit', function (e) {
        if (native.value === '' || native.value === '0') {
          e.preventDefault();
          if (errBox) { errBox.textContent = pick.dataset.pickRequired; errBox.hidden = false; }
          btn.focus(); btn.scrollIntoView({ block: 'center' });
        }
      });
      native.addEventListener('change', function () { if (errBox) errBox.hidden = true; });
    }
    document.addEventListener('click', function (e) { if (!pick.contains(e.target)) close(); });
    pick.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); btn.focus(); } });
  });

  /* ---------- Add account: pick an existing person, or type a new one ---------- */
  // "pick" hides the typed fields (and disables them so nothing is posted); "manual" is the old form.
  function setStaffMode(form, mode) {
    var pickField = form.querySelector('[data-staff-pick]');
    if (!pickField) return;
    var picking = mode === 'pick';
    pickField.hidden = !picking;
    $$('[data-staff-manual-field]', form).forEach(function (el) {
      el.hidden = picking;
      $$('input, select', el).forEach(function (inp) { if (!inp.hasAttribute('data-keep-disabled')) inp.disabled = picking; });
    });
    var pick = pickField.querySelector('.pick');
    if (picking && pick && pick.reset) pick.reset();
    var picked = pickField.querySelector('#am-picked'), err = pickField.querySelector('[data-pick-error]');
    if (picked) { picked.hidden = true; picked.textContent = ''; }
    if (err) err.hidden = true;
    form.dataset.staffMode = mode;
  }
  $$('form').forEach(function (form) {
    var pickField = form.querySelector('[data-staff-pick]');
    if (!pickField) return;
    var native = pickField.querySelector('select[name="pick_user"]'), picked = pickField.querySelector('#am-picked'), err = pickField.querySelector('[data-pick-error]');
    native.addEventListener('change', function () {
      var opt = native.options[native.selectedIndex];
      if (!opt || opt.value === '0') { picked.hidden = true; return; }
      var bits = [];
      if (opt.dataset.staffId) bits.push(pickField.dataset.l10nStaff + ' ' + opt.dataset.staffId);
      bits.push(opt.dataset.email); bits.push(opt.dataset.dept);
      picked.innerHTML = '<strong>' + opt.textContent + '</strong><br>' + bits.map(function (b) { var s = document.createElement('span'); s.textContent = b; return s.innerHTML; }).join(' · ')
        + '<br>' + pickField.dataset.l10nNow + ': ' + opt.dataset.role;
      picked.hidden = false; err.hidden = true;
    });
    var manualBtn = form.querySelector('[data-staff-manual]'), backBtn = form.querySelector('[data-staff-pick-back]');
    if (manualBtn) manualBtn.addEventListener('click', function () { setStaffMode(form, 'manual'); var n = form.querySelector('input[name="name"]'); if (n) n.focus(); });
    if (backBtn) backBtn.addEventListener('click', function () { setStaffMode(form, 'pick'); });
    form.addEventListener('submit', function (e) {
      if (form.dataset.staffMode === 'pick' && native.value === '0') {
        e.preventDefault(); err.textContent = pickField.dataset.l10nChoose; err.hidden = false;
        pickField.querySelector('.pick-btn').focus();
      }
    });
  });

  /* ---------- Ticket page, PIC: status as big buttons (the hidden <select> still carries the value) ---------- */
  var picStatus = $('.act-pic #m-status');
  if (picStatus) {
    var seg = document.createElement('div'); seg.className = 'seg'; seg.setAttribute('role', 'radiogroup');
    Array.prototype.forEach.call(picStatus.options, function (o) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'seg-btn'; b.dataset.value = o.value; b.textContent = o.textContent;
      b.setAttribute('role', 'radio');
      b.addEventListener('click', function () { picStatus.value = o.value; picStatus.dispatchEvent(new Event('change', { bubbles: true })); });
      seg.appendChild(b);
    });
    var paintSeg = function () {
      $$('.seg-btn', seg).forEach(function (b) { var on = b.dataset.value === picStatus.value; b.classList.toggle('active', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    };
    picStatus.addEventListener('change', paintSeg);
    picStatus.parentNode.insertBefore(seg, picStatus);
    picStatus.classList.add('seg-native');
    paintSeg();
  }

  /* ---------- Ticket page: show the hold-reason box only for On Hold ---------- */
  var statusSel = $('#m-status'), holdField = $('#hold-reason-field');
  if (statusSel && holdField) {
    var vendorField = $('#vendor-fields');
    var assigneeBox = $('#m-assignee');
    var kindRadios = assigneeBox ? $$('input[name="assign_kind"]', assigneeBox) : [];
    var picSel = $('#assign-pic'), vendorSel = $('#assign-vendor');
    var vendorIdSel = vendorField ? vendorField.querySelector('select[name="vendor_id"]') : null;
    var kindValue = function () {
      for (var i = 0; i < kindRadios.length; i++) { if (kindRadios[i].checked) return kindRadios[i].value; }
      return '';
    };
    // What "Assigned to" says right now: "vendor:<id>", a PIC id, or "0".
    var assigneeValue = function () {
      var kind = kindValue();
      if (kind === 'vendor' && vendorSel) return 'vendor:' + vendorSel.value;
      if (kind === 'pic' && picSel) return picSel.value;
      return '0';
    };
    var sendBtn = $('#m-send');
    // The button says where the ticket goes next, following the flow.
    var relabel = function () {
      if (!sendBtn) return;
      var value = assigneeValue(), label = sendBtn.dataset.labelDefault;
      if (statusSel.value === 'Verified' || statusSel.value === 'Closed') label = sendBtn.dataset.labelSave;
      else if (statusSel.value === 'Resolved') label = sendBtn.dataset.labelResolved;
      else if (statusSel.value === 'On Hold') label = sendBtn.dataset.labelHold;
      else if (value.indexOf('vendor:') === 0) label = sendBtn.dataset.labelVendor;
      else if (value !== '0' && picSel) label = sendBtn.dataset.labelPic;
      sendBtn.textContent = label;
    };
    var toggleHold = function () {
      holdField.hidden = statusSel.value !== 'On Hold';
      if (vendorField) vendorField.hidden = statusSel.value !== 'With Vendor';
      relabel();
    };
    // The chosen assignee decides the status: a vendor means With Vendor, a PIC means work starts.
    var followAssignee = function () {
      var value = assigneeValue();
      if (value.indexOf('vendor:') === 0) {
        var withVendor = statusSel.querySelector('option[value="With Vendor"]');
        if (withVendor) statusSel.value = 'With Vendor';
        if (vendorIdSel) vendorIdSel.value = value.slice(7);
      } else if (statusSel.value === 'With Vendor') {
        var inProg = statusSel.querySelector('option[value="In Progress"]');
        if (inProg) statusSel.value = 'In Progress';
      }
      toggleHold();
    };
    statusSel.addEventListener('change', function () {
      // Status set to With Vendor by hand: switch the decision to vendor so a vendor is named.
      if (statusSel.value === 'With Vendor' && kindRadios.length) {
        kindRadios.forEach(function (k) { k.checked = k.value === 'vendor'; });
        if (vendorIdSel && vendorSel) vendorIdSel.value = vendorSel.value;
      }
      toggleHold();
    });
    kindRadios.forEach(function (k) { k.addEventListener('change', followAssignee); });
    if (picSel) picSel.addEventListener('change', followAssignee);
    if (vendorSel) vendorSel.addEventListener('change', followAssignee);
    toggleHold();
  }

  /* ---------- System settings: departments and modules ---------- */
  /* Mirrors propose_department_code() in includes/helpers.php so the code appears as the name is typed. */
  var SKIP_WORDS = ['department', 'division', 'unit', 'section', 'office', 'of', 'the', 'and', 'for',
                    'jabatan', 'bahagian', 'seksyen', 'pejabat', 'dan', 'untuk', 'bagi', 'di', 'majlis'];
  function proposeCode(name, taken) {
    var ascii = String(name || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9 ]+/g, ' ');
    var all = ascii.trim().split(/\s+/).filter(function (w) { return w !== ''; });
    var words = all.filter(function (w) { return SKIP_WORDS.indexOf(w.toLowerCase()) === -1; });
    if (!words.length) words = all;
    var base;
    if (!words.length) base = 'DEP';
    else if (words.length === 1) base = words[0].slice(0, 3);
    else base = all.slice(0, 4).map(function (w) { return w.charAt(0); }).join('');
    base = base.replace(/^[^A-Z]+/, '') || 'DEP';
    base = base.length < 2 ? (base + 'XX').slice(0, 2) : base.slice(0, 5);
    if (taken.indexOf(base) === -1) return base;
    var stem = base.slice(0, 4);
    for (var i = 2; i <= 9; i++) { if (taken.indexOf(stem + i) === -1) return stem + i; }
    return stem + '9';
  }
  var deptAdd = $('form.dept-add');
  if (deptAdd) {
    var dName = $('[data-dept-name]', deptAdd), dCode = $('[data-dept-code]', deptAdd);
    var preview = $('[data-dept-preview]'), example = $('[data-dept-example]'), takenNote = $('[data-dept-taken]');
    var taken = (deptAdd.dataset.takenCodes || '').split(',').filter(Boolean);
    var dParent = deptAdd.querySelector('select[name="parent_id"]');
    var manual = false;
    var prefix = function () {   // "KHP-" when a Jabatan is chosen, "" for a top-level department
      if (!dParent || dParent.value === '0') return '';
      var opt = dParent.options[dParent.selectedIndex];
      return opt && opt.dataset.code ? opt.dataset.code + '-' : '';
    };
    var paintCode = function () {
      var code = dCode.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 5);
      if (code !== dCode.value) dCode.value = code;
      var topLevel = prefix() === '';
      if (!manual || code === '') { code = proposeCode(dName.value, topLevel ? taken : []); if (dName.value.trim()) dCode.value = code; }
      preview.hidden = !dName.value.trim();
      example.textContent = code ? prefix() + code + '-0001' : '';
      takenNote.hidden = !topLevel || taken.indexOf(code) === -1;
    };
    if (dParent) dParent.addEventListener('change', paintCode);
    dName.addEventListener('input', paintCode);
    dCode.addEventListener('input', function () { manual = dCode.value !== ''; paintCode(); });
    paintCode();
  }
  var deptModal = $('#dept-modal');
  if (deptModal) {
    $$('[data-modal-open="dept-modal"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var locked = btn.dataset.codeLocked === '1';
        var code = $('input[name="code"]', deptModal);
        code.readOnly = locked;
        $('[data-code-help-open]', deptModal).hidden = locked;
        $('[data-code-help-locked]', deptModal).hidden = !locked;
      });
    });
    var mCode = $('input[name="code"]', deptModal);
    mCode.addEventListener('input', function () { mCode.value = mCode.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 5); });
  }
  /* Buttons that submit a shared form (form="…") carry their own confirm text. */
  $$('button[data-confirm-text]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var form = document.getElementById(btn.getAttribute('form'));
      if (form) { form.setAttribute('data-confirm', btn.dataset.confirmText); form.dataset.confirmed = ''; }
    });
  });

  /* ---------- Manage tickets: bulk selection bar ---------- */
  var bulkForm = $('#bulk-form');
  if (bulkForm) {
    var bar = $('#bulk-bar'), countEl = $('#bulk-count'), selectAll = $('#select-all-tickets');
    var reassignSel = $('#bulk-reassign-select'), reassignBtn = $('#bulk-reassign-btn');
    var staffByDept = window.STAFF_BY_DEPT || {};
    var boxes = function () { return $$('.ticket-select', bulkForm); };

    var refresh = function () {
      var checked = boxes().filter(function (b) { return b.checked; });
      var n = checked.length;
      bar.hidden = n === 0;
      countEl.textContent = (bulkForm.dataset.l10nSelected || ':n selected').replace(':n', n);
      if (selectAll) selectAll.checked = n > 0 && n === boxes().length;
      var depts = {};
      checked.forEach(function (b) { depts[b.getAttribute('data-dept')] = true; });
      var deptIds = Object.keys(depts);
      var same = deptIds.length === 1 || (bulkForm.dataset.central === '1' && deptIds.length > 0);
      reassignSel.disabled = !same;
      reassignBtn.disabled = !same;
      reassignSel.innerHTML = '';
      var first = document.createElement('option');
      first.value = '';
      first.textContent = same ? (bulkForm.dataset.l10nReassign || 'Reassign to...') : (bulkForm.dataset.l10nMixed || 'Mixed departments');
      reassignSel.appendChild(first);
      if (same) {
        (staffByDept[deptIds[0]] || []).forEach(function (s) {
          var o = document.createElement('option');
          o.value = s.id; o.textContent = s.name + (s.role === 'admin' ? ' (' + (bulkForm.dataset.l10nAdmin || 'Admin') + ')' : '');
          reassignSel.appendChild(o);
        });
        reassignSel.title = '';
      } else {
        reassignSel.title = bulkForm.dataset.l10nMixedTitle || 'Select tickets from the same department to reassign together';
      }
    };
    boxes().forEach(function (b) { b.addEventListener('change', refresh); });
    if (selectAll) selectAll.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = selectAll.checked; }); refresh(); });
    $('#bulk-clear-btn').addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); refresh(); });
    $$('button[data-bulk-action]', bulkForm).forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        var action = btn.getAttribute('data-bulk-action');
        if (action === 'reassign' && !reassignSel.value) { e.preventDefault(); reassignSel.focus(); return; }
        $('#bulk-action').value = action;
      });
    });
    refresh();
  }

  /* ---------- Live table filter (users / admins search boxes) ---------- */
  // Settings: systems accordion search and expand / collapse all
  var sysFilter = $('#sys-filter');
  if (sysFilter) {
    var accs = $$('.sys-acc'), groups = $$('.sys-group'), none = $('.sys-none');
    var applyFilter = function () {
      var q = sysFilter.value.trim().toLowerCase(), shown = 0;
      accs.forEach(function (d) {
        var hit = !q || d.dataset.name.indexOf(q) !== -1;
        d.hidden = !hit; if (hit) { shown++; if (q) { d.open = true; } }
      });
      groups.forEach(function (g) {
        var el = g.nextElementSibling, any = false;
        while (el && !el.classList.contains('sys-group') && !el.classList.contains('sys-none')) { if (!el.hidden) { any = true; } el = el.nextElementSibling; }
        g.hidden = !any;
      });
      if (none) { none.hidden = shown > 0; }
    };
    sysFilter.addEventListener('input', applyFilter);
    $$('[data-sys-open]').forEach(function (b) { b.addEventListener('click', function () { accs.forEach(function (d) { if (!d.hidden) { d.open = true; } }); }); });
    $$('[data-sys-close]').forEach(function (b) { b.addEventListener('click', function () { accs.forEach(function (d) { d.open = false; }); }); });
  }

  $$('[data-filter-table]').forEach(function (input) {
    var table = $('#' + input.getAttribute('data-filter-table'));
    if (!table) return;
    var emptyRow = table.querySelector('[data-filter-empty]');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase(), shown = 0;
      $$('tbody tr[data-search]', table).forEach(function (tr) {
        var hit = !q || tr.getAttribute('data-search').indexOf(q) !== -1;
        tr.hidden = !hit; if (hit) shown++;
      });
      if (emptyRow) emptyRow.hidden = shown > 0;
    });
  });
})();
