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
  const source = JSON.parse(document.getElementById('duels-payload').textContent);
  const filters = document.getElementById('duels-filters');
  const summary = document.getElementById('duels-selection');
  const groupLabels = document.getElementById('duels-groups');
  const warning = document.getElementById('duels-groups-warning');
  const saveButton = document.getElementById('save-duels');
  function select() {
    return IanseoDuelFilters.selectGroups(source, {
      ages: [...filters.querySelectorAll('[name="duels-age"]:checked')].map(e=>e.value),
      weapons: [...filters.querySelectorAll('[name="duels-weapon"]:checked')].map(e=>e.value),
      sex: filters.querySelector('[name="duels-sex"]:checked')?.value || 'mixed',
      weaponMode: document.getElementById('duels-weapon-mode').value
    });
  }
  function refresh() {
    const {transfer,groups,archived,unknownSex}=select();
    summary.textContent=transfer.players.length+' / '+source.players.length+' archers retenus pour '+groups.length+' tableau'+(groups.length===1?'':'x')+'.';
    groupLabels.textContent=groups.map(g=>g.name+' : '+g.count+(g.count<2?' (pas de duel possible)':'')).join(' · ');
    const notes=[];
    if(archived)notes.push(archived+' archer(s) hors des âges U13 à S3 ou sans âge reconnu.');
    if(unknownSex)notes.push(unknownSex+' archer(s) sans sexe reconnu, disponibles uniquement en mixte.');
    if(groups.some(g=>g.count<2))notes.push('Un tableau d’un seul archer est désactivé dans Duels.');
    if(document.getElementById('duels-weapon-mode').value==='merged')notes.push('Ne mélangez les armes que si les scores sont comparables.');
    warning.textContent=notes.join(' ');
    const playable=groups.some(g=>g.count>=2);
    openButton.disabled=saveButton.disabled=!playable;
  }
  const info = document.getElementById('duels-status');
  const openButton = document.getElementById('open-duels');
  let cancel = () => {};
  openButton.onclick = () => {
    cancel();
    const {transfer:payload,groups}=select();
    if(!groups.some(g=>g.count>=2))return;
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
  saveButton.onclick = () => {
    const {transfer:payload,groups}=select();
    if(!groups.some(g=>g.count>=2))return;
    const url = URL.createObjectURL(new Blob([JSON.stringify(payload)], {type:'application/json'}));
    const a = document.createElement('a');
    a.href=url;
    a.download='classement-ianseo-duels.json';
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  };
  filters.onchange=refresh;
  for(const [id,value] of [['duels-ages-all',true],['duels-ages-none',false]]){
    document.getElementById(id).onclick=()=>{filters.querySelectorAll('[name="duels-age"]').forEach(e=>e.checked=value);refresh();};
  }
  refresh();
})();
