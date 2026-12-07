import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';
const paths=["/soutenir/","/en/support/"];
const port=18742,origin='http://127.0.0.1:'+port;
const server=spawn('php',['-S','127.0.0.1:'+port,'-t','.'],{stdio:'ignore'});
let browser;
const audit=[];
try{
  let started=false;
  for(let i=0;i<30;i++){try{await fetch(origin+paths[0]);started=true;break;}catch{await new Promise(r=>setTimeout(r,200));}}
  assert(started,'Local PHP server unavailable');
  browser=await chromium.launch({headless:true,args:['--no-proxy-server']});
  mkdirSync('test-results/support',{recursive:true});
  for(const path of paths){
    const page=await browser.newPage({viewport:{width:390,height:900}});
    await page.route('**/*',route=>{
      const u=new URL(route.request().url());
      return u.origin===origin||u.protocol==='data:'||u.protocol==='blob:'?route.continue():route.abort();
    });
    const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
    assert.equal(response.status(),200);
    await page.evaluate(()=>document.fonts.ready);
    assert.equal(await page.locator('a[href="https://revolut.me/jasumino"]').count(),1);
    const buttons=page.locator('a.support-button,a.support-submit,a.btn,a.tipeee-project-cart-iframe');
    assert(await buttons.count()>0);
    for(const mode of [false,true]){
      await page.evaluate(mode=>{
        document.documentElement.dataset.vevakAccessible=String(mode);
        document.documentElement.classList.toggle('a11y-readable',mode);
        document.body.classList.toggle('accessible',mode);
      },mode);
      for(const width of [320,375,390,430,768,1280]){
        await page.setViewportSize({width,height:900});
        for(const button of await buttons.all()){
          if(!await button.isVisible())continue;
          const state=()=>button.evaluate(e=>{
            const rgb=s=>{const m=s.match(/rgba?\(([^)]+)\)/);if(!m)return [0,0,0,0];const a=m[1].split(/[,\s/]+/).filter(Boolean).map(Number);return [a[0],a[1],a[2],a.length>3?a[3]:1];};
            const over=(f,b)=>[0,1,2].map(i=>f[i]*f[3]+b[i]*(1-f[3])).concat(1);
            const lum=c=>[0,1,2].map(i=>{const v=c[i]/255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);
            const stack=[];for(let p=e;p;p=p.parentElement)stack.push(rgb(getComputedStyle(p).backgroundColor));
            const bg=stack.reverse().reduce((b,f)=>over(f,b),[255,255,255,1]),s=getComputedStyle(e),fg=over(rgb(s.color),bg),a=lum(bg),b=lum(fg),rect=e.getBoundingClientRect();
            const large=parseFloat(s.fontSize)>=24||(parseFloat(s.fontSize)>=18.66&&parseInt(s.fontWeight)>=700);
            return {label:e.innerText.trim(),href:e.getAttribute('href'),contrast:+((Math.max(a,b)+.05)/(Math.min(a,b)+.05)).toFixed(2),threshold:large?3:4.5,height:rect.height,width:rect.width,overflow:rect.left< -1||rect.right>document.documentElement.clientWidth+1,clipped:e.scrollWidth>e.clientWidth+2||e.scrollHeight>e.clientHeight+2};
          });
          for(const kind of ['normal','hover','focus']){
            if(kind==='hover')await button.hover();
            if(kind==='focus'){await page.mouse.move(0,0);await button.focus();}
            const s=await state();
            const direct=/revolut\.me|weropay\.eu/.test(s.href||'');
            audit.push({path,mode,width,kind,...s});
            assert(s.contrast>=s.threshold&&!s.overflow&&!s.clipped&&(!direct||s.height>=44&&s.width>=44),JSON.stringify({path,mode,width,kind,...s}));
          }
          if(width===390&&/revolut\.me/.test(await button.getAttribute('href')))await button.screenshot({path:'test-results/support/'+path.replace(/[^a-z]/gi,'-')+'-'+Number(mode)+'.png',animations:'disabled'});
          await button.blur();await page.mouse.move(0,0);
        }
      }
    }
    await page.close();
  }
  console.log('SUPPORT_VISUAL_OK '+JSON.stringify({pages:paths,measurements:audit.length,minContrast:Math.min(...audit.map(x=>x.contrast)),widths:[320,375,390,430,768,1280],modes:['normal','accessible'],states:['normal','hover','focus']}));
}finally{if(browser)await browser.close();server.kill();}
