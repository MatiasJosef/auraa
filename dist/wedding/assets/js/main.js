const head=document.getElementById('head'),up=document.getElementById('up');
addEventListener('scroll',()=>{head.classList.toggle('scrolled',scrollY>40);up.classList.toggle('show',scrollY>700)},{passive:true});
const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('on');io.unobserve(e.target)}}),{threshold:.12});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));
const co=new IntersectionObserver(es=>es.forEach(e=>{if(!e.isIntersecting)return;co.unobserve(e.target);
  const n=+e.target.dataset.n,t0=performance.now();
  (function tick(t){const p=Math.min((t-t0)/1500,1);e.target.textContent=Math.round(n*(1-Math.pow(1-p,3)));if(p<1)requestAnimationFrame(tick)})(t0);
}),{threshold:.6});
document.querySelectorAll('[data-n]').forEach(el=>co.observe(el));
/* падающие лепестки */
const P=['🌸','🤍','✿'];let last=0;
addEventListener('scroll',()=>{const now=Date.now();if(now-last<900||scrollY<200)return;last=now;
  const p=document.createElement('span');p.className='petal';p.textContent=P[Math.random()*P.length|0];
  p.style.left=Math.random()*100+'vw';p.style.animationDuration=(6+Math.random()*6)+'s';p.style.fontSize=(12+Math.random()*14)+'px';
  document.body.appendChild(p);setTimeout(()=>p.remove(),13000);
},{passive:true});
document.getElementById('ctaForm').addEventListener('submit',e=>{e.preventDefault();e.target.style.display='none';document.getElementById('formOk').style.display='block'});
