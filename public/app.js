const f = document.querySelector('#f'), $ = s => document.querySelector(s);
const el = (t, text, c) => { const e = document.createElement(t); if (text != null) e.textContent = text; if (c) e.className = c; return e; };
const api = async q => { const r = await fetch('api.php?' + new URLSearchParams(q)), j = await r.json(); if (!r.ok) throw new Error(j.error); return j; };
let page = 1, turn = 0;
async function load() {
  const mine = ++turn;
  try {
    const r = await api({ what: 'search', page, ...Object.fromEntries(new FormData(f)) });
    if (mine !== turn) return;
    $('#count').textContent = r.total ? `${r.total.toLocaleString()} directives, page ${page} of ${Math.ceil(r.total / 20)}` : 'Nothing matches. Try fewer words.';
    $('#prev').disabled = page < 2; $('#next').disabled = page * 20 >= r.total;
    $('#list').replaceChildren(...r.rows.map(d => {
      const a = el('article'), h = el('h3', `AD ${d.number}`), link = el('a', 'Full text'), more = el('details');
      h.append(el('span', d.replaced_by ? `Replaced by ${d.replaced_by}` : 'Not replaced', d.replaced_by ? 'st old' : 'st'));
      link.href = d.url;
      const meta = el('p', `${d.maker}, ${d.kind}. Published ${d.published}${d.effective ? ', effective ' + d.effective : ''}. `, 'meta'); meta.append(link);
      more.append(el('summary', 'History of this directive'));
      more.ontoggle = async () => {
        if (!more.open || more.querySelector('ol')) return;
        const c = await api({ what: 'chain', number: d.number }), ol = el('ol', null, 'chain');
        ol.append(...c.map(x => el('li', `${x.number}${x.published ? ', published ' + x.published : ' (older than this data)'}${+x.current ? ', newest' : ''}`, +x.current ? 'now' : '')));
        more.append(ol);
      };
      a.append(h, meta, el('p', d.summary), more);
      return a;
    }));
  } catch (e) { $('#count').textContent = e.message; }
}
let wait; f.oninput = () => { clearTimeout(wait); wait = setTimeout(() => { page = 1; load(); }, 200); }; f.onsubmit = e => e.preventDefault();
$('#prev').onclick = () => { page--; load(); }; $('#next').onclick = () => { page++; load(); };
document.querySelectorAll('.maker').forEach(b => b.onclick = () => { f.maker.value = b.dataset.maker; page = 1; load(); f.scrollIntoView({ block: 'start' }); });
load();
