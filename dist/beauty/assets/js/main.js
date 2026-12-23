const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}}),{threshold:.12});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));
/* лепестки в hero */
const hz=document.getElementById('heroZone');
if(!matchMedia('(prefers-reduced-motion: reduce)').matches){
for(let i=0;i<10;i++){const p=document.createElement('span');p.className='petal';p.textContent='✿';
p.style.left=(4+Math.random()*92)+'%';p.style.fontSize=(10+Math.random()*10)+'px';
p.style.animationDuration=(9+Math.random()*9)+'s';p.style.animationDelay=(-Math.random()*12)+'s';hz.appendChild(p)}
}
/* до/после */
const ba=document.getElementById('ba');
const setX=cx=>{const r=ba.getBoundingClientRect();ba.style.setProperty('--x',Math.max(4,Math.min(96,(cx-r.left)/r.width*100))+'%')};
let drag=false;
ba.addEventListener('pointerdown',e=>{drag=true;ba.setPointerCapture(e.pointerId);setX(e.clientX)});
ba.addEventListener('pointermove',e=>{if(drag)setX(e.clientX)});
ba.addEventListener('pointerup',()=>drag=false);
document.getElementById('bookForm').addEventListener('submit',e=>{e.preventDefault();e.target.style.display='none';document.getElementById('bookOk').style.display='block'});
