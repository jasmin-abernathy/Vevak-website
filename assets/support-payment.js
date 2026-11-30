(() => {
  const box=document.querySelector('[data-paypal-choice]');
  if(!box)return;
  fetch('/soutenir/paypal-disponible.php',{cache:'no-store',credentials:'same-origin'})
    .then(r=>r.ok?r.json():null).then(x=>{
      if(x?.paypal!==true)return;
      box.hidden=false;
      box.querySelectorAll('input').forEach(e=>e.disabled=false);
    }).catch(()=>{});
})();
