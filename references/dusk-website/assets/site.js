'use strict';
(() => {
 document.documentElement.classList.remove('no-js');
 const de=document.documentElement.lang==='de', main=document.querySelector('main'),nav=document.getElementById('nav'),mobile=document.getElementById('mobile'),dialog=document.getElementById('searchdialog'),q=document.getElementById('sitequery'),results=document.getElementById('searchresults');
 const home=document.body.dataset.home;
 const toRoute=route=>route==='home'?home:home.replace(/index\.html$/,route+'/index.html');
 const closeMenus=()=>document.querySelectorAll('.navtrigger').forEach(b=>{b.setAttribute('aria-expanded','false');b.nextElementSibling.hidden=true});
 const closeNav=()=>{nav.classList.remove('open');mobile.setAttribute('aria-expanded','false');closeMenus()};
 const normalize=s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/ß/g,'ss');
 const dir=main.querySelector('[data-directory]');
 if(dir){let cat='All';const input=dir.querySelector('[data-filter-search]'),items=[...dir.querySelectorAll('.catalogitem')];
  function filter(){let count=0;let term=normalize(input.value.trim());items.forEach(el=>{let show=(cat==='All'||el.dataset.category===cat)&&normalize(el.dataset.search).includes(term);el.hidden=!show;if(show)count++});dir.querySelector('[data-results]').textContent=de?count+' '+(count===1?'Konzept angezeigt':'Konzepte angezeigt'):count+' '+(count===1?'concept':'concepts')+' shown';dir.querySelector('[data-empty]').hidden=count!==0}
  dir.querySelectorAll('[data-category-filter]').forEach(b=>{b.setAttribute('aria-pressed',String(b.classList.contains('active')));b.addEventListener('click',()=>{cat=b.dataset.categoryFilter;dir.querySelectorAll('[data-category-filter]').forEach(c=>{c.classList.toggle('active',c===b);c.setAttribute('aria-pressed',String(c===b))});filter()})});input.addEventListener('input',filter);filter();
 }
 function fillSearch(){let words=normalize(q.value.trim()).split(/\s+/).filter(Boolean);let list=(window.DUSK_PAGES||[]).filter(p=>words.every(w=>normalize(p.title+' '+p.desc+' '+p.route).includes(w))).slice(0,20);results.replaceChildren();if(!list.length){const p=document.createElement('p');p.textContent=de?'Keine passenden Seiten. Versuche eine andere Suche.':'No matching pages. Try a different search.';results.append(p);return}list.forEach(p=>{const a=document.createElement('a');a.href=toRoute(p.route);const div=document.createElement('div'),b=document.createElement('b'),s=document.createElement('span');b.textContent=p.title;s.textContent=p.desc;div.append(b,s);a.append(div);const arrow=document.createElement('span');arrow.textContent='→';a.append(arrow);results.append(a)})}
 function openSearch(value=''){if(!dialog.open){q.value=value;fillSearch();dialog.showModal();q.focus()}}
 q.addEventListener('input',fillSearch);document.getElementById('open-search').addEventListener('click',()=>openSearch());document.getElementById('close-search').addEventListener('click',()=>dialog.close());dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()});
 document.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();openSearch()}if(e.key==='Escape')closeNav()});
 mobile.addEventListener('click',()=>{let open=nav.classList.toggle('open');mobile.setAttribute('aria-expanded',String(open));if(!open)closeMenus()});
 document.querySelectorAll('.navtrigger').forEach(b=>b.addEventListener('click',e=>{e.stopPropagation();let open=b.getAttribute('aria-expanded')!=='true';closeMenus();b.setAttribute('aria-expanded',String(open));b.nextElementSibling.hidden=!open}));
 document.addEventListener('click',e=>{if(!e.target.closest('.navgroup'))closeMenus()});
 main.querySelectorAll('[data-open-search]').forEach(el=>{el.addEventListener('focus',()=>openSearch());el.addEventListener('click',()=>openSearch())});
})();
