/* StatDesk beacon. Runs only when the statistics consent script tag is printed.
   Sends one tiny same-origin request with the desk, language and nonce. No
   cookie value is read here, and no IP is sent. The server derives the country
   from the request and stores only a two-letter code. */
(function(){
  var el=document.getElementById('bd-statdesk-hit');
  if(!el||typeof navigator==='undefined'||typeof JSON==='undefined') return;
  try{
    var body=JSON.stringify({desk:el.getAttribute('data-desk')||'',language:el.getAttribute('data-language')||'',nonce:el.getAttribute('data-nonce')||''});
    fetch(el.getAttribute('data-endpoint'),{method:'POST',headers:{'Content-Type':'application/json'},body:body,keepalive:true,credentials:'same-origin'}).catch(function(){});
  }catch(e){}
})();
