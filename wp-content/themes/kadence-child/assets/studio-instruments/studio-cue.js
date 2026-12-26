(function(){
  var K="hw_studio_sound",A=null;
  var N={
    tick:[[540,0,.045,.06,1,260]],
    deal:[[330,0,.11,.045,0,415]],
    ok:[[587.33,0,.22,.08,1],[880,.065,.32,.075,0]],
    bad:[[185,0,.16,.09,1,112]],
    streak:[[587.33,0,.18,.07,1],[739.99,.06,.22,.075,1],[880,.12,.34,.08,0]],
    complete:[[293.66,0,.55,.07,1],[369.99,.05,.55,.065,0],[440,.1,.6,.07,0],[587.33,.16,.72,.065,0]],
    forge:[[220,0,.95,.085,1],[440,.04,.85,.07,0],[659.25,.1,.9,.065,0],[880,.18,1.05,.06,0],[1318.5,.28,.85,.035,0]]
  };
  function ctx(){
    var C=window.AudioContext||window.webkitAudioContext;
    if(!C)return null;
    if(!A){try{A=new C()}catch(e){return null}}
    if(A.state==="suspended")A.resume().catch(function(){});
    return A;
  }
  function on(){try{var v=localStorage.getItem(K);return v===null||v==="1"}catch(e){return true}}
  function set(v){try{localStorage.setItem(K,v?"1":"0")}catch(e){}}
  function play(c){
    if(!on())return;
    var a=ctx();if(!a||!N[c])return;
    for(var i=0;i<N[c].length;i++){
      var n=N[c][i],t=a.currentTime+n[1],o=a.createOscillator(),g=a.createGain();
      o.type=n[4]?"triangle":"sine";
      o.frequency.setValueAtTime(n[0],t);
      if(n[5]!==undefined)o.frequency.exponentialRampToValueAtTime(Math.max(40,n[5]),t+n[2]);
      g.gain.setValueAtTime(.0001,t);
      g.gain.linearRampToValueAtTime(n[3],t+.012);
      g.gain.exponentialRampToValueAtTime(.0001,t+n[2]);
      o.connect(g);g.connect(a.destination);o.start(t);o.stop(t+n[2]+.02);
    }
  }
  window.hwStudioCue={on:on,set:set,play:play};
})();

