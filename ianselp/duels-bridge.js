(() => {
  const format = 'ianseo-duels-v1';
  const destination = document.getElementById('duels-url');
  const storageKey = 'ianseo-duels-origin-v1';
  function validOrigin(value) {
    try {
      const url = new URL(value.trim());
      if (url.protocol==='https:' && url.hostname.endsWith('.chatgpt.site') &&
          !url.username && !url.password && !url.port &&
          url.pathname==='/' && !url.search && !url.hash) return url.origin;
    } catch {}
    return null;
  }
  try {
    destination.value = validOrigin(localStorage.getItem(storageKey) || '') || '';
  } catch {}
  const payload = JSON.parse(document.getElementById('duels-payload').textContent);
  const info = document.getElementById('duels-status');
  const openButton = document.getElementById('open-duels');
  let cancel = () => {};
  openButton.onclick = () => {
    cancel();
    const site = validOrigin(destination.value);
    if (!site) {
      info.textContent = 'Saisissez l’adresse HTTPS de votre appli Duels sur chatgpt.site, sans page ni paramètres.';
      destination.focus();
      return;
    }
    destination.value = site;
    try { localStorage.setItem(storageKey,site); } catch {}
    const token = Array.from(crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2,'0')).join('');
    const target = window.open(site + '/#ianseo=' + token, '_blank');
    if (!target) {
      info.textContent = 'Le navigateur a bloqué l’onglet. Autorisez son ouverture ou téléchargez le classement .json.';
      return;
    }
    info.textContent = 'En attente de l’appli Duels. Connectez-vous si nécessaire. Si le transfert n’aboutit pas, téléchargez le classement .json.';
    const receive = e => {
      if (e.origin !== site || e.source !== target || e.data?.token !== token) return;
      if (e.data.type === format + ':ready') {
        target.postMessage({type:format+':data', token, payload}, site);
      } else if (e.data.type === format + ':received') {
        cancel();
        info.textContent = 'Classement reçu par Duels. Vérifiez-le dans l’appli avant de le charger.';
      }
    };
    window.addEventListener('message', receive);
    const timeout = setTimeout(() => {
      cancel();
      info.textContent = 'Transfert direct non confirmé. Si Duels est ouvert et connecté, réessayez, ou téléchargez le classement .json.';
    }, 45000);
    cancel = () => { clearTimeout(timeout); window.removeEventListener('message', receive); };
  };
  document.getElementById('save-duels').onclick = () => {
    const url = URL.createObjectURL(new Blob([JSON.stringify(payload)], {type:'application/json'}));
    const a = document.createElement('a');
    a.href=url;
    a.download='classement-ianseo-duels.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  };
})();
