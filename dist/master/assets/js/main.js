const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.12});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));
/* счётчики */
const cio=new IntersectionObserver(es=>es.forEach(e=>{if(!e.isIntersecting)return;cio.unobserve(e.target);
const el=e.target,end=+el.dataset.count,t0=performance.now();
(function f(t){const p=Math.min(1,(t-t0)/1400);el.textContent=Math.round(end*(1-Math.pow(1-p,3))).toLocaleString('ru-RU');if(p<1)requestAnimationFrame(f)})(t0);
}),{threshold:.6});
document.querySelectorAll('[data-count]').forEach(el=>cio.observe(el));
/* табы услуг */
document.querySelectorAll('.srv-tab').forEach(b=>b.addEventListener('click',()=>{
document.querySelectorAll('.srv-tab').forEach(x=>x.classList.toggle('on',x===b));
document.querySelectorAll('.price-grid').forEach(g=>g.classList.toggle('hide',g.id!=='tab-'+b.dataset.tab));
document.querySelectorAll('#tab-'+b.dataset.tab+' .reveal').forEach(el=>el.classList.add('in'));
}));
/* FAQ */
document.querySelectorAll('.faq-q').forEach(q=>q.addEventListener('click',()=>{
const it=q.parentElement,a=it.querySelector('.faq-a'),open=it.classList.contains('open');
document.querySelectorAll('.faq-item.open').forEach(x=>{x.classList.remove('open');x.querySelector('.faq-a').style.maxHeight=0});
if(!open){it.classList.add('open');a.style.maxHeight=a.scrollHeight+'px'}
}));
/* форма */
document.getElementById('leadForm').addEventListener('submit',e=>{e.preventDefault();e.target.style.display='none';document.getElementById('formOk').style.display='block'});
