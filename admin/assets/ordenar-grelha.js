/* Ordenar uma grelha de cartões a arrastar (pega) ou com setas, a guardar sozinho (16/12/2026).
   Usado nas fotografias de um álbum da Galeria (admin/galeria-album.php).

   Marcação:
     <ol data-ordenar-grelha="pagina.php?id=7">      → POST acao=ordenar&ids=3,1,2  (resposta JSON {ok:true})
       <li data-id="3">
         <b class="ga-num"></b> <span class="ga-pega"></span>
         <button data-mover="-1"> <button data-mover="1">   (sem JavaScript são botões de envio do formulário)
   O cartão a arrastar segue o ponteiro; os outros abrem lugar (deslizam, salvo com «reduzir movimento»). */
(function () {
    'use strict';
    var grelha = document.querySelector('[data-ordenar-grelha]');
    if (!grelha) return;
    var url = grelha.getAttribute('data-ordenar-grelha');
    var reduz = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

    var estado = document.createElement('div');
    estado.className = 'sl-estado'; estado.setAttribute('role', 'status'); estado.setAttribute('aria-live', 'polite');
    estado.style.visibility = 'hidden';   // escondido, o aviso vazio deixava uma ponta escura à vista no fundo do ecrã
    document.body.appendChild(estado);
    var temporizador = null;
    function avisar(txt, erro) {
        estado.style.visibility = 'visible';
        estado.textContent = txt; estado.classList.toggle('is-erro', !!erro); estado.classList.add('is-visivel');
        clearTimeout(temporizador);
        temporizador = setTimeout(function () {
            estado.classList.remove('is-visivel');
            temporizador = setTimeout(function () { estado.style.visibility = 'hidden'; }, 320);
        }, erro ? 5000 : 1800);
    }

    window.avisoGuardado = avisar;   // usado por galeria-album.js (ocultar/mostrar)

    function cartoes() { return [].slice.call(grelha.children).filter(function (c) { return c.dataset.id; }); }
    function numerar() {
        var cs = cartoes();
        cs.forEach(function (c, i) {
            var n = c.querySelector('.ga-num'); if (n) n.textContent = (i + 1) + '.º';
            var a = c.querySelector('[data-mover="-1"]'), b = c.querySelector('[data-mover="1"]');
            if (a) a.disabled = i === 0; if (b) b.disabled = i === cs.length - 1;
        });
    }
    function guardar(mexido) {
        var dados = new FormData();
        dados.append('acao', 'ordenar');
        dados.append('ids', cartoes().map(function (c) { return c.dataset.id; }).join(','));
        fetch(url, { method: 'POST', body: dados, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.erro || ''); }); })
            .then(function () {
                avisar('Ordem guardada');
                grelha.dispatchEvent(new CustomEvent('ordem-guardada', { bubbles: true }));
                if (mexido && !reduz) { mexido.classList.remove('sl-guardado'); void mexido.offsetWidth; mexido.classList.add('sl-guardado'); }
            })
            .catch(function (e) { avisar(e.message || 'Não foi possível guardar a ordem. Tente de novo.', true); });
    }
    // os cartões deslizam para o novo lugar (FLIP) em vez de saltarem
    function animar(mudar, fixo) {
        var antes = new Map();
        cartoes().forEach(function (c) { if (c !== fixo) antes.set(c, c.getBoundingClientRect()); });
        mudar();
        if (reduz) return;
        antes.forEach(function (r, c) {
            var agora = c.getBoundingClientRect(), dx = r.left - agora.left, dy = r.top - agora.top;
            if (!dx && !dy) return;
            c.style.transition = 'none'; c.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
            requestAnimationFrame(function () {
                c.style.transition = 'transform .22s cubic-bezier(.22,1,.36,1)'; c.style.transform = '';
                setTimeout(function () { c.style.transition = ''; }, 240);
            });
        });
    }

    // Setas (com JavaScript não recarregam a página; as legendas por guardar ficam como estão)
    grelha.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mover]'); if (!b) return;
        e.preventDefault();
        if (b.disabled) return;
        var c = b.closest('[data-id]'), dir = +b.getAttribute('data-mover');
        var alvo = dir < 0 ? c.previousElementSibling : c.nextElementSibling;
        if (!alvo) return;
        animar(function () { if (dir < 0) grelha.insertBefore(c, alvo); else grelha.insertBefore(alvo, c); });
        numerar(); guardar(c);
        var mesmo = c.querySelector('[data-mover="' + dir + '"]');
        (mesmo.disabled ? c.querySelector('[data-mover="' + (-dir) + '"]') : mesmo).focus();
    });

    // Arrastar pela pega
    grelha.addEventListener('pointerdown', function (e) {
        var pega = e.target.closest('.ga-pega'); if (!pega || e.button > 0) return;
        e.preventDefault();
        var c = pega.closest('[data-id]');
        var x0 = e.clientX, y0 = e.clientY, ox0 = c.offsetLeft, oy0 = c.offsetTop, inicial = cartoes().indexOf(c);
        c.classList.add('ga-a-arrastar'); document.body.classList.add('ga-arrastando');
        try { pega.setPointerCapture(e.pointerId); } catch (x) {}
        function seguir(ev) {
            c.style.transform = 'translate(' + (ev.clientX - x0 - (c.offsetLeft - ox0)) + 'px,' + (ev.clientY - y0 - (c.offsetTop - oy0)) + 'px)';
        }
        function mover(ev) {
            seguir(ev);
            var sob = document.elementFromPoint(ev.clientX, ev.clientY);
            var alvo = sob && sob.closest('[data-id]');
            if (!alvo || alvo === c || alvo.parentNode !== grelha || alvo.style.transform) { autoRolar(ev); return; }
            var cs = cartoes(), ic = cs.indexOf(c), ia = cs.indexOf(alvo);
            // mexem-se os OUTROS cartões e não o arrastado: tirar o arrastado do sítio no DOM cortava o
            // seguimento do ponteiro (o browser larga a captura quando o elemento sai da página)
            animar(function () {
                var k;
                if (ic < ia) { for (k = ic + 1; k <= ia; k++) grelha.insertBefore(cs[k], c); }
                else { var ref = c.nextElementSibling; for (k = ia; k < ic; k++) grelha.insertBefore(cs[k], ref); }
            }, c);
            numerar(); seguir(ev); autoRolar(ev);
        }
        // perto da beira da janela, a página rola (álbuns grandes)
        function autoRolar(ev) {
            var m = 60, h = window.innerHeight;
            if (ev.clientY < m) window.scrollBy(0, -12); else if (ev.clientY > h - m) window.scrollBy(0, 12);
        }
        function largar() {
            pega.removeEventListener('pointermove', mover); pega.removeEventListener('pointerup', largar); pega.removeEventListener('pointercancel', largar);
            document.body.classList.remove('ga-arrastando');
            c.style.transition = reduz ? 'none' : 'transform .2s cubic-bezier(.22,1,.36,1)'; c.style.transform = '';
            setTimeout(function () { c.classList.remove('ga-a-arrastar'); c.style.transition = ''; }, 210);
            if (cartoes().indexOf(c) !== inicial) guardar(c);
        }
        pega.addEventListener('pointermove', mover); pega.addEventListener('pointerup', largar); pega.addEventListener('pointercancel', largar);
    });

    numerar();
})();
