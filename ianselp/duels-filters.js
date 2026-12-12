(function (global) {
  'use strict';
  const WEAPONS = {CO:'Poulies',BB:'Barebow',CL:'Classique'};
  const AGES = ['U13','U15','U18','U21','S1','S2','S3'];
  function selectGroups(payload, opts) {
    const allowedAges = new Set(opts.ages.filter(a=>AGES.includes(a)));
    const bows = ['CO','CL','BB'].filter(w=>opts.weapons.includes(w));
    const groups = [];
    const selected = [];
    const grouped = new Map();
    const archived = payload.players.filter(p=>!AGES.includes(p.age)).length;
    let unknownSex=0;
    for(const p of payload.players) {
      if(!allowedAges.has(p.age)||!bows.includes(p.weapon))continue;
      if(opts.sex!=='mixed'&&!['h','f'].includes(p.sex)){unknownSex++;continue;}
      if(['h','f'].includes(opts.sex)&&p.sex!==opts.sex)continue;
      let key=p.weapon,label=WEAPONS[p.weapon];
      if(opts.weaponMode==='merged') {
        key='ALL';label=bows.map(w=>WEAPONS[w]).join(' + ');
      } else if(opts.weaponMode==='recurve'&&p.weapon!=='CO'&&bows.includes('CL')&&bows.includes('BB')) {
        key='CLBB';label='Classique + barebow';
      }
      if(opts.sex!=='mixed') {
        key+=':'+p.sex;
        label+=' · '+(p.sex==='h'?'Hommes':'Femmes');
      }
      let group=grouped.get(key);
      if(!group){
        group={id:'g'+(groups.length+1),name:label,count:0};
        grouped.set(key,group);groups.push(group);
      }
      group.count++;
      // The public app needs only the supported bow, score, name and bracket ID.
      const {name,weapon,score,ten,nine}=p;
      selected.push({name,weapon,score,ten,nine,group:group.id});
    }
    return {
      transfer:{format:payload.format,tournament:payload.tournament,ties:payload.ties,
        players:selected,groups:groups.map(({id,name})=>({id,name}))},
      groups,archived,unknownSex
    };
  }
  global.IanseoDuelFilters={selectGroups};
})(globalThis);
