const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.15});
document.querySelectorAll('.reveal,#gauge,#diagPanel').forEach(el=>io.observe(el));
const cio=new IntersectionObserver(es=>es.forEach(e=>{if(!e.isIntersecting)return;cio.unobserve(e.target);
const el=e.target,end=+el.dataset.count,t0=performance.now();
(function f(t){const p=Math.min(1,(t-t0)/1500);el.textContent=Math.round(end*(1-Math.pow(1-p,3))).toLocaleString('ru-RU');if(p<1)requestAnimationFrame(f)})(t0);
}),{threshold:.6});
document.querySelectorAll('[data-count]').forEach(el=>cio.observe(el));
document.getElementById('bookForm').addEventListener('submit',e=>{e.preventDefault();e.target.style.display='none';document.getElementById('bookOk').style.display='block'});
