@props([
    'name'  => 'visiting_person',
    'value' => '',
    'idName' => 'host_id',
    'idValue' => null,
    'placeholder' => 'Start typing a name…',
])

{{-- Type-ahead over the admin-managed staff list. Typing a couple of letters
     brings up matching people so the front desk can pick a host in one tap,
     instead of scrolling a hardcoded dropdown. A free-typed name is still
     accepted for anyone not on the list yet. --}}
<div class="hostpick" data-host-picker>
    <input type="text"
           name="{{ $name }}"
           class="form-control hostpick-input"
           value="{{ $value }}"
           placeholder="{{ $placeholder }}"
           autocomplete="off"
           role="combobox"
           aria-expanded="false"
           aria-autocomplete="list"/>
    <input type="hidden" name="{{ $idName }}" value="{{ $idValue }}" class="hostpick-id"/>
    <div class="hostpick-menu" role="listbox" hidden></div>
</div>

@once
  @push('styles')
  <style>
    .hostpick{position:relative;}
    .hostpick-menu{position:absolute;z-index:60;top:calc(100% + 3px);left:0;right:0;max-height:250px;overflow-y:auto;
                   background:var(--surface);border:1.5px solid var(--border);border-radius:var(--r-sm);
                   box-shadow:var(--shadow-md);}
    .hostpick-opt{display:flex;align-items:center;gap:var(--s-2);padding:var(--s-2) var(--s-3);cursor:pointer;border-bottom:1px solid var(--border-light);}
    .hostpick-opt:last-child{border-bottom:none;}
    .hostpick-opt:hover,.hostpick-opt.active{background:var(--brand-light);}
    .hostpick-av{width:26px;height:26px;border-radius:50%;background:var(--surface-3);color:var(--ink-3);
                 font-size:var(--fs-xs);font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
    .hostpick-opt.is-stake .hostpick-av{background:var(--brand);color:var(--surface);}
    .hostpick-nm{font-size:var(--fs-md);font-weight:600;color:var(--ink);line-height:1.3;}
    .hostpick-dg{font-size:var(--fs-xs);color:var(--ink-3);}
    .hostpick-empty{padding:var(--s-2) var(--s-3);font-size:var(--fs-sm);color:var(--ink-3);}
  </style>
  @endpush

  @push('scripts')
  <script>
  (function () {
    const ENDPOINT = @json(route('employees.search'));

    function initPicker(root) {
      const input = root.querySelector('.hostpick-input');
      const hidden = root.querySelector('.hostpick-id');
      const menu  = root.querySelector('.hostpick-menu');
      let items = [], active = -1, timer;

      function close() { menu.hidden = true; active = -1; input.setAttribute('aria-expanded','false'); }

      function choose(item) {
        input.value  = item.label;
        hidden.value = item.id;
        close();
      }

      function render() {
        if (!items.length) {
          menu.innerHTML = '<div class="hostpick-empty">No match — the typed name will be saved as-is.</div>';
          menu.hidden = false;
          return;
        }
        menu.innerHTML = items.map((it, i) =>
          `<div class="hostpick-opt${i === active ? ' active' : ''}" role="option" data-i="${i}">
             <div class="hostpick-av">${it.name.charAt(0).toUpperCase()}</div>
             <div>
               <div class="hostpick-nm">${it.name}</div>
               ${it.designation ? `<div class="hostpick-dg">${it.designation}</div>` : ''}
             </div>
           </div>`).join('');
        menu.hidden = false;
        input.setAttribute('aria-expanded','true');
        menu.querySelectorAll('.hostpick-opt').forEach(el => {
          el.addEventListener('mousedown', e => { e.preventDefault(); choose(items[+el.dataset.i]); });
        });
      }

      input.addEventListener('input', function () {
        // Typing a new name invalidates any previously picked staff record.
        hidden.value = '';
        const q = this.value.trim();
        clearTimeout(timer);
        if (!q) { close(); return; }
        timer = setTimeout(async () => {
          try {
            const res = await fetch(`${ENDPOINT}?q=${encodeURIComponent(q)}`, {
              headers: { 'Accept': 'application/json' }
            });
            items = res.ok ? await res.json() : [];
          } catch (e) { items = []; }
          active = -1;
          render();
        }, 150);
      });

      input.addEventListener('keydown', function (e) {
        if (menu.hidden || !items.length) return;
        if (e.key === 'ArrowDown')      { e.preventDefault(); active = (active + 1) % items.length; render(); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); active = (active - 1 + items.length) % items.length; render(); }
        else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); choose(items[active]); }
        else if (e.key === 'Escape')    { close(); }
      });

      input.addEventListener('blur', () => setTimeout(close, 120));
    }

    document.querySelectorAll('[data-host-picker]').forEach(initPicker);
  })();
  </script>
  @endpush
@endonce
