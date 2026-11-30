(() => {
  const box=document.querySelector('[data-paypal-choice]');
  if(!box)return;
  const form=box.closest('form'),submit=form?.querySelector('button[type="submit"]');
  const controls=[...box.querySelectorAll('input[type="radio"]')];
  fetch('/soutenir/paypal-disponible.php',{cache:'no-store',credentials:'same-origin'})
    .then(r=>r.ok?r.json():null).then(x=>{
      if(!x)return;
      const allowed=controls.filter(e=>x[e.value]===true);
      controls.forEach(e=>{e.disabled=!allowed.includes(e);e.checked=false;e.closest('label').hidden=e.disabled;});
      if(!allowed.length){if(submit)submit.disabled=true;return;}
      const preferred=allowed.find(e=>e.value==='paypal')||allowed[0];
      preferred.checked=true;box.hidden=false;
      if(submit)submit.disabled=false;
    }).catch(()=>{});
})();
