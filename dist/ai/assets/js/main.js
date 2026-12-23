const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.12});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));
/* нейросеть на canvas */
(function(){
if(reduced)return;
const cv=document.getElementById('net'),cx=cv.getContext('2d');let W,H,pts=[],raf;
function size(){const d=Math.min(devicePixelRatio||1,2);W=cv.clientWidth;H=cv.clientHeight;cv.width=W*d;cv.height=H*d;cx.setTransform(d,0,0,d,0,0);
pts=Array.from({length:Math.min(70,Math.round(W/22))},()=>({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.35,vy:(Math.random()-.5)*.35,r:1+Math.random()*1.8}))}
function tick(){raf=requestAnimationFrame(tick);cx.clearRect(0,0,W,H);
for(const p of pts){p.x+=p.vx;p.y+=p.vy;if(p.x<0||p.x>W)p.vx*=-1;if(p.y<0||p.y>H)p.vy*=-1}
for(let i=0;i<pts.length;i++)for(let j=i+1;j<pts.length;j++){const a=pts[i],b=pts[j],dx=a.x-b.x,dy=a.y-b.y,d=dx*dx+dy*dy;
if(d<16000){cx.strokeStyle=`rgba(139,92,246,${(1-d/16000)*.35})`;cx.lineWidth=1;cx.beginPath();cx.moveTo(a.x,a.y);cx.lineTo(b.x,b.y);cx.stroke()}}
for(const p of pts){cx.fillStyle='rgba(34,211,238,.8)';cx.beginPath();cx.arc(p.x,p.y,p.r,0,6.2832);cx.fill()}}
size();tick();addEventListener('resize',size,{passive:true});
document.addEventListener('visibilitychange',()=>{if(document.hidden)cancelAnimationFrame(raf);else tick()});
})();
/* печатающийся текст */
(function(){
const words=['ИИ отвечает клиентам.','ИИ оформляет документы.','ИИ ведёт аналитику.','ИИ принимает звонки.'];
const el=document.getElementById('typing');
if(reduced){el.textContent=words[0];return}
let wi=0,ci=0,del=false;
(function step(){const w=words[wi];
el.textContent=w.slice(0,ci);
if(!del){ci++;if(ci>w.length){del=true;return setTimeout(step,1700)}}
else{ci--;if(ci===0){del=false;wi=(wi+1)%words.length}}
setTimeout(step,del?28:62)})();
})();
/* счётчики */
const cio=new IntersectionObserver(es=>es.forEach(e=>{if(!e.isIntersecting)return;cio.unobserve(e.target);
const el=e.target,end=+el.dataset.count,t0=performance.now();
(function f(t){const p=Math.min(1,(t-t0)/1400);el.textContent=Math.round(end*(1-Math.pow(1-p,3)));if(p<1)requestAnimationFrame(f)})(t0);
}),{threshold:.6});
document.querySelectorAll('[data-count]').forEach(el=>cio.observe(el));
/* ROI-калькулятор */
const $=id=>document.getElementById(id);
const fmt=n=>Math.round(n).toLocaleString('ru-RU');
function roi(){
const p=+$('rPeople').value,h=+$('rHours').value,r=+$('rRate').value;
$('vPeople').textContent=p;$('vHours').textContent=h;$('vRate').textContent=fmt(r)+' ₽';
[['rPeople',1,30],['rHours',2,30],['rRate',200,1500]].forEach(([id,mn,mx])=>{const el=$(id);el.style.setProperty('--p',((el.value-mn)/(mx-mn)*100)+'%')});
const hours=p*h*48*.65,save=hours*r,impl=89000+p*22000;
$('roiSum').textContent=fmt(save)+' ₽';
$('roiHours').textContent=fmt(hours);
$('roiWeeks').textContent=fmt(hours/(p*40));
$('roiPayback').textContent='≈ '+Math.max(1,Math.round(impl/(save/12)))+' мес';
}
['rPeople','rHours','rRate'].forEach(id=>$(id).addEventListener('input',roi));roi();
/* FAQ */
document.querySelectorAll('.faq-q').forEach(q=>q.addEventListener('click',()=>{
const it=q.parentElement,a=it.querySelector('.faq-a'),open=it.classList.contains('open');
document.querySelectorAll('.faq-item.open').forEach(x=>{x.classList.remove('open');x.querySelector('.faq-a').style.maxHeight=0});
if(!open){it.classList.add('open');a.style.maxHeight=a.scrollHeight+'px'}
}));
document.getElementById('ctaForm').addEventListener('submit',e=>{e.preventDefault();e.target.style.display='none';document.getElementById('ctaOk').style.display='block'});
