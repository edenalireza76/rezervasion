(() => {
  'use strict';
  const selector='.icos-v2[data-config]', mounted=new WeakSet();
  const fa=v=>String(v).replace(/\d/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d]);
  const latin=v=>v.replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)&15));
  const weekdays=['ش','ی','د','س','چ','پ','ج'];
  const months='فروردین اردیبهشت خرداد تیر مرداد شهریور مهر آبان آذر دی بهمن اسفند'.split(' ');
  const paths={
    surgery:'M5 5h14v14H5z M12 8v8M8 12h8',
    therapy:'M3 12h5l3-8 3 16 3-8h4',
    ampoule:'M16 3l5 5m-8-2 5 5M3 21l4-4M6 14l8-8 4 4-8 8H6zM10 10l2 2M17 7l2-2',
    nutrition:'M12 9C1 2 2 22 10 20l2-1 2 1c8 2 9-18-2-11ZM12 9c0-4 3-6 6-6 0 3-2 5-6 6ZM12 9 9 4',
    beauty:'M10 4l2.5 6L18 12l-5.5 2L10 20l-2-6-6-2 6-2zM19 2v6m-3-3h6M19 16v5m-2.5-2.5h5',
    check:'M5 12l4 4L19 6', next:'M19 12H5m6-6-6 6 6 6',back:'M5 12h14m-6-6 6 6-6 6',
    calendar:'M4 5h16v16H4zM8 3v5m8-5v5M4 10h16m-12 5 3 3 5-5',
    clock:'M12 3a9 9 0 1 0 .01 0M12 7v5l4 2',
    person:'M12 3a4 4 0 1 0 .01 0M4 21a8 7 0 0 1 16 0',
    shield:'M12 2l8 3v6q0 7-8 11-8-4-8-11V5zM8 12l3 3 5-6'
  };
  function icon(key) {
    const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
    const p=document.createElementNS(svg.namespaceURI,'path');
    p.setAttribute('d',paths[key] || paths.calendar);
    svg.setAttribute('viewBox','0 0 24 24'); svg.setAttribute('aria-hidden','true');
    svg.append(p);return svg;
  }
  function el(tag,cls='',text) {
    const n=document.createElement(tag); if(cls)n.className='iv-'+cls;
    if(text!=null)n.textContent=text; return n;
  }
  function btn(label,cls,handler) {
    const n=el('button',cls,label);n.type='button';
    n.addEventListener('click',handler);return n;
  }
  function labelDate(row) {
    const [y,m,d]=row.jalali.split('/').map(Number);
    const wd=['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'][new Date(row.date+'T12:00Z').getUTCDay()];
    return fa(wd+' '+d+' '+months[m-1]+' '+y);
  }
  async function send(endpoint,params,saving=false) {
    const controller=new AbortController(), timer=setTimeout(()=>controller.abort(),saving?33000:18000);
    try {
      const url=new URL(endpoint,location.href);
      if(url.origin!==location.origin)throw Error('origin');
      const response=await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
        signal:controller.signal,body:new URLSearchParams(params)});
      const result=await response.json();
      if(response.ok && result?.success===true && result.data)return result.data;
      if(result?.success===false && result.data?.reason)throw Object.assign(Error('rejected'),{reason:result.data.reason});
      throw Error('unknown');
    } finally {clearTimeout(timer);}
  }
  function mount(root) {
    const cfg=JSON.parse(root.dataset.config),t=cfg.text;
    const hex=cfg.accent.replace('#','').replace(/^(.)(.)(.)$/,'$1$1$2$2$3$3');
    const rgb=hex.match(/../g).map(c=>parseInt(c,16));
    if(rgb[0]*299+rgb[1]*587+rgb[2]*114>145000)root.style.setProperty('--action','#164baf');
    const steps=['خدمت','تاریخ','ساعت','مشخصات','بازبینی'];
    const titles=[t.stepService,t.stepDay,t.stepTime,t.stepDetails,'بازبینی و ثبت'];
    let step=0,service='',date=null,time='',days=[],month='',ticket='',busy=false,seq=0,mode='local';
    let amount=0,challenge='',cooldown=0,verify=false,digits=6,resendDelay=60;
    const otp=el('input');otp.type='text';otp.inputMode='numeric';otp.autocomplete='one-time-code';otp.maxLength=6;otp.dir='ltr';
    otp.placeholder='۱۲۳۴۵۶';
    function money(){return (amount/10).toLocaleString('fa-IR')+' تومان';}
    const head=el('header','hero'),brand=el('div','brand'),progress=el('ol','steps');
    brand.append(icon('calendar'),el('strong','title',t.title));
    const counter=el('span','counter');
    head.append(brand,counter);
    const main=el('div','main'), view=el('div','view'),message=el('p','error'),heading=el('h3','heading');
    const foot=el('div','foot'), context=el('div','context');
    message.setAttribute('role','alert');message.tabIndex=-1;heading.tabIndex=-1;
    main.append(heading,context,message,view,foot);
    root.replaceChildren(head,progress,main);
    const form=el('form','fields');
    function input(text,type,max,complete) {
      const label=el('label','field',text),n=el(type==='textarea'?'textarea':'input');
      if(type!=='textarea')n.type=type;
      n.required=type!=='textarea';n.maxLength=max;n.autocomplete=complete;
      label.append(n);form.append(label);return n;
    }
    const name=input(t.name,'text',60,'name'),phone=input(t.phone,'tel',22,'tel');
    phone.dir='ltr';phone.placeholder='۰۹۱۲۱۲۳۴۵۶۷';
    const note=t.noteOn?input(t.note,'textarea',200,'off'):null;
    if(note)note.placeholder='از درج اطلاعات پزشکی غیرضروری خودداری کنید.';
    const trap=el('input','trap');trap.autocomplete='off';trap.tabIndex=-1;trap.setAttribute('aria-hidden','true');form.append(trap);
    const terms=el('input'); terms.type='checkbox';
    if(t.termsOn){const l=el('label','terms');terms.required=true;l.append(terms,t.terms);form.append(l);}
    const enter=el('button','trap','ادامه');enter.type='submit';enter.tabIndex=-1;enter.setAttribute('aria-hidden','true');form.append(enter);
    form.addEventListener('submit',e=>{e.preventDefault();if(step===3)advance();});
    function error(text,field) {
      message.textContent=text;
      if(field){field.setAttribute('aria-invalid','true');field.focus();}else message.focus();
    }
    form.addEventListener('input',e=>{e.target.removeAttribute('aria-invalid');message.textContent='';});
    function mobile(){return latin(phone.value).replace(/[\s()\-‌‎‏]/g,'').replace(/^(?:\+98|0098|98)(?=9\d{9}$)/,'0');}
    function valid(){
      if(!form.reportValidity())return false;
      if(name.value.trim().length<2||!/\p{L}/u.test(name.value))return error('نام و نام خانوادگی را کامل وارد کنید.',name);
      if(!/^09\d{9}$/.test(mobile()))return error('شماره موبایل را با ۰۹ و در ۱۱ رقم وارد کنید.',phone);
      return true;
    }
    function advance() {
      if(busy)return;
      if(step===3&&!valid())return;
      if(step===4){
        if(verify&&challenge&&!new RegExp('^[0-9]{'+digits+'}$').test(latin(otp.value)))return error('کد شش رقمی را وارد کنید.',otp);
        return save();
      }
      if(step===0)return load();
      render(step+1);
    }
    function selected(){return [service,date,time,true,true][step];}
    function footer(){
      const back=btn(step?'بازگشت':'','back',()=>{if(!busy){++seq;render(step-1);}});
      if(step)back.prepend(icon('back'));else back.hidden=true;
      const next=btn(busy?'در حال پردازش…':step===4&&verify?(challenge?(amount?'پرداخت بیعانه':'ثبت نوبت'):'دریافت کد تأیید'):step===4?(mode==='portal'?'ثبت درخواست نوبت':t.button):'ادامه','next',advance);
      next.append(icon(step===4?'check':'next'));
      next.disabled=busy||!selected();back.disabled=busy;
      const hint=el('small','hint','به وقت تهران');hint.prepend(icon('clock'));
      foot.replaceChildren(step?back:hint,next);
      root.setAttribute('aria-busy',String(busy));
    }
    function option(host,label,cls,on,fn,key) {
      const b=btn('',cls,()=>{
        if(busy)return;
        host.querySelectorAll('button[aria-pressed]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));
        fn();message.textContent='';footer();
      });
      if(key){const i=el('span','symbol');i.append(icon(key));b.append(i);}
      b.append(el('span','label',label));
      if(key){const mark=el('span','mark');mark.append(icon('check'));b.append(mark);}
      b.setAttribute('aria-pressed',String(on));host.append(b);return b;
    }
    function calendar(){
      const all=[...new Set(days.map(x=>x.jalali.slice(0,7)))];
      const ix=all.indexOf(month), part=days.filter(x=>x.jalali.startsWith(month));
      const [y,m]=month.split('/').map(Number);
      const bar=el('div','month'),grid=el('div','grid');
      function move(delta) {month=all[ix+delta];date=null;time='';calendar();footer();}
      const prev=btn('','arrow',()=>move(-1)),next=btn('','arrow',()=>move(1));
      prev.append(icon('back'));next.append(icon('next'));prev.disabled=ix===0;next.disabled=ix===all.length-1;
      prev.setAttribute('aria-label','ماه قبل');next.setAttribute('aria-label','ماه بعد');
      bar.append(prev,el('b','',months[m-1]+' '+fa(y)),next);
      weekdays.forEach(w=>grid.append(el('span','wd',w)));
      const start=(new Date(part[0].date+'T12:00Z').getUTCDay()+1)%7;
      for(let i=0;i<start;i++)grid.append(el('span'));
      part.forEach(row=>{
        const b=option(grid,fa(Number(row.jalali.slice(-2))),'day',row===date,()=>{date=row;time='';});
        b.disabled=!row.times.length;
        b.title=labelDate(row)+(row.closed?'، تعطیل':b.disabled?'، بدون ظرفیت':'، '+fa(row.times.length)+' زمان آزاد');
        b.setAttribute('aria-label',b.title);if(row.closed)b.classList.add('iv-off');
      });
      const legend=el('div','legend');
      ['آزاد','بدون ظرفیت','تعطیل'].forEach(x=>legend.append(el('span','',x)));
      view.replaceChildren(bar,grid,legend);
    }
    function recap(){
      const list=el('dl','review');
      const fields=[['خدمت',cfg.services[service]],['روز',labelDate(date)],['ساعت',fa(time)],['نام',name.value.trim()],['موبایل',fa(mobile())]];
      if(amount)fields.push(['بیعانه',money()]);
      if(note?.value.trim())fields.push([t.note,note.value.trim()]);
      fields.forEach(([k,v])=>list.append(el('dt','',k),el('dd','',v)));
      if(verify){
        view.append(list,el('p','muted',amount?'برای نگه‌داشتن این نوبت به نام شما، ابتدا شماره موبایلتان را تأیید کنید. پس از آن ۱۰ دقیقه فرصت دارید تا بیعانه را پرداخت کرده و نوبت خود را نهایی کنید.':'برای ثبت نوبت، ابتدا شماره همراه خود را تأیید کنید.'));
        if(challenge){
          const label=el('label','field','کد تأیید ارسال‌شده به '+fa(mobile())+' — '+fa(digits)+' رقم');
          label.append(otp);
          const again=btn('ارسال مجدد','back',()=>{if(!busy&&Date.now()>=cooldown)save(true);});
          view.append(label,again);
          function tick(){
            if(!again.isConnected)return;
            const left=Math.ceil((cooldown-Date.now())/1000);
            again.disabled=left>0;
            again.textContent=left>0?'ارسال مجدد تا '+fa(left)+' ثانیه':'ارسال مجدد';
            if(left>0)setTimeout(tick,1000);
          }
          tick();
        }
        return;
      }
      view.append(list,el('p','muted',mode==='portal'?'درخواست در وردپرس ذخیره و به پرتال کلینیک ارسال می‌شود.':'با ثبت نهایی، این ساعت برای شما رزرو می‌شود و نیازی به تأیید پذیرش ندارید.'));
    }
    function render(n,focus=true) {
      if(n!==4){challenge='';otp.value='';}
      step=n;message.textContent='';context.replaceChildren();view.replaceChildren();progress.replaceChildren();
      counter.textContent=fa('مرحله '+(n+1)+' از ۵');
      steps.forEach((s,i)=>{
        const li=el('li',i===step?'active':i<step?'past':'future');
        const badge=el('span','badge',i<step?'':fa(i+1));if(i<step)badge.append(icon('check'));
        if(i===step)li.setAttribute('aria-current','step');li.append(badge,s);progress.append(li);
      });
      heading.textContent=titles[n].replace(/^[۰-۹0-9]+[.،\-]\s*/,'');
      if(!n) {
        context.textContent=t.intro;
        const box=el('div','cards');
        Object.entries(cfg.services).forEach(([k,v])=>option(box,v,'card',service===k,()=>{
          if(service!==k){service=k;dayReset();}
        },k));
        view.append(box);
      } else {
        if(n<4)context.textContent=[cfg.services[service],n>1?labelDate(date):'',n>2?fa(time):''].filter(Boolean).join('  ·  ');
        if(amount&&n<4)context.textContent+=' · بیعانه '+money();
        if(n===1)calendar();
        if(n===2){
          const box=el('div','hours');
          date.times.forEach(x=>option(box,fa(x),'time',time===x,()=>{time=x;}));view.append(box);
        }
        if(n===3)view.append(form);
        if(n===4)recap();
      }
      footer();
      view.style.animation='none';void view.offsetHeight;view.style.animation='';
      if(focus)heading.focus();
    }
    function dayReset(){date=null;time='';ticket='';days=[];}
    async function load(notice=''){
      if(busy)return;
      const version=++seq;busy=true;footer();message.textContent='';
      try {
        const response=await send(cfg.endpoint,{action:'icos_slots',service});
        if(seq!==version)return;
        busy=false;dayReset();days=response.days;ticket=response.ticket;mode=response.mode;amount=Number(response.amount)||0;verify=Boolean(response.otp_required||amount);digits=Number(response.otp_digits)||6;resendDelay=Number(response.otp_cooldown)||60;otp.maxLength=digits;otp.placeholder=''.padStart(digits,'۰');titles[4]=amount?'تأیید موبایل و پرداخت': 'بازبینی و ثبت';
        if(!Array.isArray(days)||!days.length||!ticket)throw Error('data');
        const available=days.find(x=>x.times.length);
        month=(available||days[0]).jalali.slice(0,7);
        render(1);if(notice||!available)error(notice||t.empty);
      }catch(e){
        busy=false;render(0);error(e.reason==='closed'?t.closed:'دریافت زمان‌ها ممکن نشد. برای تلاش دوباره «ادامه» را بزنید.');
      }
    }
    function end(data){
      const known=!!data;
      form.reset();progress.remove();counter.textContent=known?'پایان':'پیگیری';
      const box=el('div','done'),seal=el('span','seal');
      seal.append(icon(known?'check':'clock'));
      heading.textContent=known?(data.state==='confirmed'?t.successTitle:'درخواست شما ثبت شد'):'نتیجه ارسال مشخص نیست';
      box.append(seal,heading);
      if(known) {
        const when=data.existing?labelDate({date:data.day,jalali:data.jalali})+' · '+fa(data.time):cfg.services[service]+' · '+labelDate(date)+' · '+fa(time);
        if(data.existing)heading.textContent=data.state==='confirmed'?'شما قبلاً نوبت گرفته‌اید':'درخواست نوبت شما ثبت شده است';
        box.append(el('p','appointment-time',when),el('div','receipt','کد پیگیری'),el('bdi','code',data.reference));
        if(data.paid)box.append(el('p','paid-line','بیعانه پرداخت شده ✓'));
      }
      box.append(el('p','muted',!known?'برای جلوگیری از ثبت تکراری، قبل از ارسال مجدد با پذیرش تماس بگیرید.':
        data.sync==='review'?'درخواست در سایت ذخیره شد. وضعیت ثبت در پرتال را با کد پیگیری از پذیرش بپرسید.':data.state==='confirmed'?'لطفاً در تاریخ و ساعت تعیین‌شده در کلینیک حضور داشته باشید.':'برای تأیید نهایی منتظر پاسخ پذیرش بمانید.'));
      if(known&&data.state==='confirmed'&&t.address){const address=el('div','address');address.append(el('strong','','آدرس مطب'),el('p','',t.address));if(t.map){const a=el('a','map-link','مسیریابی با نشان');a.href=t.map;a.target='_blank';a.rel='noopener noreferrer';address.append(a);}box.append(address);}
      main.replaceChildren(box);heading.focus();root.removeAttribute('aria-busy');
    }
    async function save(resend=false){
      const fields={action:'icos_save',ticket,service,day:date.date,clock:time,patient:name.value.trim(),mobile:mobile(),
        note:note?.value.trim()||'',accept:terms.checked?'1':'0',website:trap.value};
      const sending=verify&&(!challenge||resend);
      if(verify)Object.assign(fields,{action:sending?'icos_send_code':'icos_save',amount,challenge,otp:latin(otp.value)});
      busy=true;footer();message.textContent='';
      try {
        const data=await send(cfg.endpoint,fields,true);
        if(sending){
          if(!/^[a-f0-9]{32}$/.test(data.challenge))throw Error('challenge');
          challenge=data.challenge;cooldown=Date.now()+1000*(Number(data.cooldown)||resendDelay);busy=false;otp.value='';render(4);otp.focus();return;
        }
        if(data.existing){end(data);return;}
        if(amount){
          if(!/^[A-Za-z0-9]{20,64}$/.test(data.authority))throw Error('payment');
          location.assign('https://payment.zarinpal.com/pg/StartPay/'+data.authority);return;
        }
        end(/^IC-[A-Z0-9]{10}$/.test(data.reference)?data:null);
      }catch(e){
        busy=false;
        if(e.reason==='otp'){footer();return error('کد درست نیست یا منقضی شده. کد را بررسی کنید یا دوباره بگیرید.',otp);}
        if(e.reason==='sms'||(sending&&!e.reason)){challenge='';render(4);return error('ارسال کد تأیید نشد. یک دقیقه دیگر دوباره تلاش کنید.');}
        if(e.reason==='config'){footer();return error('سرویس نوبت‌دهی آماده نیست. با پذیرش تماس بگیرید.');}
        if(e.reason==='gateway'){challenge='';render(4);return error('اتصال به درگاه انجام نشد. نوبت ثبت نشده است.');}
        if(e.reason==='rate'){footer();return error('تعداد تلاش‌ها زیاد است. کمی بعد دوباره امتحان کنید.');}
        if(e.reason==='expired'){render(0);return error('زمان یا تنظیمات فرم تغییر کرده است. صفحه را تازه کنید.');}
        if(e.reason==='taken')return load('فهرست به‌روز شد. لطفاً زمان را دوباره انتخاب کنید.');
        if(e.reason==='duplicate'||e.reason==='payment_pending'){footer();return error(e.reason==='duplicate'?'این شماره یک نوبت فعال دارد. برای تغییر با پذیرش تماس بگیرید.':'برای این شماره یک پرداخت در حال بررسی است. لطفاً دوباره پرداخت نکنید و با پذیرش تماس بگیرید.');}
        if(e.reason==='fields'){render(3);return error('مشخصات و پذیرش شرایط را بررسی کنید.');}
        if(e.reason==='closed'){render(0);return error(t.closed);}
        if(e.reason==='rate'||e.reason==='portal'||e.reason==='storage'){footer();return error('ثبت انجام نشد. کمی بعد دوباره تلاش کنید.');}
        end(null);
      }
    }
    render(0,false);
    send(cfg.endpoint,{action:'icos_existing'}).then(data=>{if(data.existing&&!busy&&step===0)end(data);}).catch(()=>{});
  }
  function scan(node) {
    if(node.nodeType!==1)return;
    for(const root of node.matches(selector)?[node]:node.querySelectorAll(selector)) {
      if(mounted.has(root))continue;
      mounted.add(root);
      try{mount(root);}catch(_){root.textContent='نمایش فرم ممکن نشد. لطفاً با پذیرش تماس بگیرید.';}
    }
  }
  function start(){
    scan(document.body);
    new MutationObserver(list=>list.forEach(r=>{if(!r.target.closest?.(selector))r.addedNodes.forEach(scan);}))
      .observe(document.body,{subtree:true,childList:true});
  }
  if(document.body)start();else document.addEventListener('DOMContentLoaded',start,{once:true});
})();
