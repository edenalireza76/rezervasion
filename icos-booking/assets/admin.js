document.addEventListener('click', event => {
  if (event.target.closest('.ib .ib-cancel') && !window.confirm('این نوبت در وردپرس لغو و ساعت آن آزاد شود؟ لغو در پرتال جداگانه است.')) event.preventDefault();
});
(() => {
  const box=document.querySelector('.ib #ib-off');
  if(!box || !window.Intl)return;
  const fa=v=>String(v).replace(/\d/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d]);
  const fmt=new Intl.DateTimeFormat('en-US-u-ca-persian',{year:'numeric',month:'2-digit',day:'2-digit',timeZone:'Asia/Tehran'});
  const label=new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'long',timeZone:'Asia/Tehran'});
  function parts(date){
    const p={};fmt.formatToParts(date).forEach(x=>p[x.type]=x.value);
    return p;
  }
  const day=86400000, today=Date.now();
  let first=today-(Number(parts(today).day)-1)*day;
  const panel=document.createElement('div');panel.className='ib-calendar';
  box.parentNode.insertBefore(panel,box.previousElementSibling);
  function node(tag,text){const n=document.createElement(tag);n.textContent=text;panel.append(n);return n;}
  function button(text,fn){
    const b=node('button',text);b.type='button';b.addEventListener('click',fn);return b;
  }
  function dates(){
    return box.value.trim().split(/[\s,،;]+/).filter(Boolean).map(s=>s.replace(/[۰-۹٠-٩]/g,d=>d.charCodeAt(0)&15).replace(/-/g,'/').replace(/\/(\d)(?=\/|$)/g,'/0$1'));
  }
  function paint(){
    panel.replaceChildren();
    button('‹',()=>{first-=Number(parts(first-day).day)*day;paint()}).setAttribute('aria-label','ماه قبل');
    node('strong',label.format(first));
    const key=parts(first).month;
    let length=29;
    while(length<31&&parts(first+length*day).month===key)length++;
    button('›',()=>{first+=length*day;paint()}).setAttribute('aria-label','ماه بعد');
    ['ش','ی','د','س','چ','پ','ج'].forEach(w=>node('small',w));
    const offset=(new Date(first+12600000).getUTCDay()+1)%7;
    for(let i=0;i<offset;i++)node('span','');
    const chosen=dates();
    for(let i=0;i<length;i++){
      const p=parts(first+day*i), value=[p.year,p.month,p.day].join('/');
      const b=button(fa(i+1),()=>{
        const list=dates(), on=list.includes(value);
        box.value=fa((on?list.filter(x=>x!==value):list.concat(value)).sort().join('\n'));
        b.setAttribute('aria-pressed',String(!on));
      });
      b.title=fa(value);b.setAttribute('aria-label',fa(value));b.setAttribute('aria-pressed',String(chosen.includes(value)));
    }
  }
  box.addEventListener('input',paint);paint();
})();
