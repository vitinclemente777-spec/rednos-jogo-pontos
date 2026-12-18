/* Clube RedNos: botão "Jogar e ganhar" + janela do jogo por cima do site.
   Para usar no seu site, coloque antes de </body>:
     <script src="/clube/clube-widget.js"></script>
   Se a página tiver um elemento com a classe .rn-baixo, o botão entra dentro dele.
   Se não tiver, aparece um botão flutuante no canto da tela.
   Link direto: seusite.com.br/?clube=1 abre o jogo. */
(function(){
  if(window.rnClube)return;window.rnClube=true;
  var st=document.createElement('style');
  st.textContent=
    '.rn-clube{margin-top:12px;text-align:center}'+
    '.rn-clube p{margin:0 0 8px;color:#f4d58a;font:600 14px/1.4 Inter,system-ui,sans-serif;text-shadow:0 1px 3px #000}'+
    '.rn-clube .rn-btn{width:100%}'+
    '.rn-clube-flut{position:fixed;right:16px;bottom:16px;z-index:999;border:0;border-radius:999px;padding:12px 18px;background:linear-gradient(110deg,#d6a33d,#fff1b8,#d6a33d);color:#140d02;font:800 15px Inter,system-ui,sans-serif;box-shadow:0 6px 20px rgba(0,0,0,.45);cursor:pointer}'+
    '.rn-clube-jan{position:fixed;inset:0;z-index:1000;background:rgba(0,0,0,.86);display:none}'+
    '.rn-clube-jan.on{display:block}'+
    '.rn-clube-jan iframe{display:block;width:100%;height:100%;border:0;background:#030407}'+
    '@media(min-width:700px){.rn-clube-jan iframe{width:480px;height:min(92vh,860px);margin:4vh auto 0;border-radius:16px;box-shadow:0 0 0 1px rgba(244,213,138,.35),0 20px 60px #000}}';
  document.head.appendChild(st);

  var jan=null;
  function abrir(){
    if(!jan){
      jan=document.createElement('div');jan.className='rn-clube-jan';
      jan.innerHTML='<iframe src="/clube/" title="Clube RedNos: Memória do Tigre"></iframe>';
      jan.addEventListener('click',function(e){if(e.target===jan)fechar()});
      document.body.appendChild(jan);
    }
    jan.classList.add('on');document.documentElement.style.overflow='hidden';
  }
  function fechar(){if(jan)jan.classList.remove('on');document.documentElement.style.overflow=''}
  window.addEventListener('message',function(e){if(e.origin===location.origin&&e.data==='rn-clube-fechar')fechar()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')fechar()});
  window.rnAbrirClube=abrir;

  function montar(){
    var baixo=document.querySelector('.rn-baixo');
    if(baixo){
      if(!baixo.querySelector('.rn-clube')){
        var b=document.createElement('div');b.className='rn-clube';
        b.innerHTML='<p>Comprou com a gente? Seus pontos viram desconto. Bora jogar!</p><button type="button" class="rn-btn">Jogar e ganhar</button>';
        b.querySelector('button').addEventListener('click',abrir);
        baixo.appendChild(b);
      }
    }else if(!document.querySelector('.rn-clube-flut')){
      var f=document.createElement('button');f.type='button';f.className='rn-clube-flut';f.textContent='Jogar e ganhar';
      f.addEventListener('click',abrir);document.body.appendChild(f);
    }
    if(/[?&]clube=1\b/.test(location.search))abrir();
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',montar);else montar();
}());
