/* Página de um álbum da Galeria (16/12/2026):
   1) Enviar fotografias a largar na página ou a escolher, uma a uma em segundo plano, com progresso.
      As grandes (telemóvel: 4 a 12 MB) são reduzidas no browser antes de enviar (lado maior até 2560 px,
      JPEG 0,85), por isso deixam de falhar por excederem o limite do servidor e chegam mais depressa.
      Formatos que o servidor recusa pelo nome (.jfif, por exemplo) são regravados como .jpg.
   2) Ocultar/mostrar uma fotografia sem recarregar.
   3) Painel «Na página inicial»: interruptor do álbum e atualização depois de cada mudança.
   Sem JavaScript, o formulário de envio e os botões continuam a funcionar (recarregam a página). */
(function () {
    'use strict';
    var MAX_LADO = 2560, MAX_BYTES = 1.5 * 1024 * 1024, QUALIDADE = 0.85;
    var aceites = /\.(jpe?g|png|webp|gif)$/i;

    var avisar = function (txt, erro) { if (window.avisoGuardado) window.avisoGuardado(txt, erro); };

    /* ---------- painel «Na página inicial» ---------- */
    function urlPainel() {
        var z = document.querySelector('[data-enviar-fotos]') || document.querySelector('[data-ordenar-grelha]');
        return z ? (z.getAttribute('data-enviar-fotos') || z.getAttribute('data-ordenar-grelha')) : null;
    }
    function atualizarPainel() {
        var u = urlPainel(), velho = document.getElementById('painelInicio');
        if (!u || !velho) return;
        fetch(u + '&painel=1', { credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var novo = doc.getElementById('painelInicio');
                if (novo) velho.replaceWith(document.importNode(novo, true));
            })
            .catch(function () {});
    }
    function enviar(u, campos) {
        var d = new FormData();
        Object.keys(campos).forEach(function (k) { d.append(k, campos[k]); });
        return fetch(u, { method: 'POST', body: d, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error(j.erro || ''); return j; }); });
    }
    document.addEventListener('ordem-guardada', atualizarPainel);
    document.addEventListener('change', function (e) {
        var c = e.target.closest('[data-apresentacao]'); if (!c) return;
        var ligado = c.checked;
        enviar(urlPainel(), { acao: 'apresentacao', valor: ligado ? '1' : '0' })
            .then(function () { avisar(ligado ? 'O álbum entra na apresentação da página inicial' : 'O álbum saiu da apresentação da página inicial'); atualizarPainel(); })
            .catch(function () { c.checked = !ligado; avisar('Não foi possível guardar. Tente de novo.', true); });
    });

    /* ---------- ocultar / mostrar ---------- */
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-visivel]'); if (!b) return;
        e.preventDefault();
        var cartao = b.closest('[data-id]'), grelha = b.closest('[data-ordenar-grelha]');
        if (!cartao || !grelha) return;
        var mostrar = cartao.classList.contains('is-oculta');
        b.disabled = true;
        enviar(grelha.getAttribute('data-ordenar-grelha'), { acao: 'visivel', id: cartao.dataset.id, valor: mostrar ? '1' : '0' })
            .then(function (j) {
                if (j.capaMudou) { location.reload(); return; }   // a capa passou para outra fotografia
                cartao.classList.toggle('is-oculta', !mostrar);
                var nome = (cartao.querySelector('input[type=text]') || {}).value || 'esta fotografia';
                b.querySelector('span').textContent = mostrar ? 'Ocultar' : 'Mostrar';
                b.querySelector('i').className = 'bi ' + (mostrar ? 'bi-eye-slash' : 'bi-eye');
                b.setAttribute('aria-pressed', mostrar ? 'false' : 'true');
                b.setAttribute('aria-label', (mostrar ? 'Ocultar' : 'Mostrar') + ' «' + nome + '» no site');
                b.value = cartao.dataset.id + ':' + (mostrar ? '0' : '1');
                // uma fotografia oculta não pode ser capa: «Definir capa» passa a texto inativo (e volta a ligação ao mostrar)
                var capa = cartao.querySelector('.ga-acoes > :first-child');
                if (capa && !cartao.classList.contains('is-capa')) {
                    var href = capa.getAttribute('href') || capa.getAttribute('data-capa-href');
                    var novo = document.createElement(mostrar ? 'a' : 'span');
                    novo.className = 'btn secondary' + (mostrar ? '' : ' is-inativo');
                    novo.textContent = 'Definir capa';
                    if (mostrar) novo.setAttribute('href', href);
                    else { novo.setAttribute('data-capa-href', href); novo.title = 'Uma fotografia oculta não pode ser a capa'; }
                    capa.replaceWith(novo);
                }
                avisar(mostrar ? 'Fotografia de novo visível no site' : 'Fotografia oculta: deixa de aparecer no site');
                atualizarPainel();
            })
            .catch(function (er) { avisar(er.message || 'Não foi possível guardar. Tente de novo.', true); })
            .then(function () { b.disabled = false; });
    });

    /* ---------- enviar fotografias ---------- */
    var zona = document.querySelector('[data-enviar-fotos]');
    if (!zona || !window.FormData || !window.XMLHttpRequest) return;
    var url = zona.getAttribute('data-enviar-fotos');
    var input = zona.querySelector('input[type=file]');
    var escolher = zona.querySelector('.ga-largar__escolher');
    var form = zona.closest('form');
    var fila = form.querySelector('.ga-fila');
    var resumo = form.querySelector('.ga-fila-resumo');
    zona.classList.add('js-pronto');
    escolher.hidden = false;
    escolher.addEventListener('click', function () { input.click(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); });

    var pendentes = [], aEnviar = false, enviadas = 0, falhadas = 0;

    function linha(nome) {
        var li = document.createElement('li');
        var n = document.createElement('span'); n.textContent = nome; n.title = nome;
        var p = document.createElement('progress'); p.max = 100; p.value = 0; p.setAttribute('aria-label', 'Progresso de ' + nome);
        var est = document.createElement('em'); est.textContent = 'Em espera';
        li.appendChild(n); li.appendChild(p); li.appendChild(est);
        fila.appendChild(li);
        return { li: li, barra: p, estado: est };
    }
    function acrescentar(ficheiros) {
        [].slice.call(ficheiros).forEach(function (f) {
            if (!/^image\//.test(f.type) && !aceites.test(f.name)) { var l = linha(f.name); l.li.classList.add('is-erro'); l.estado.textContent = 'Não é uma fotografia'; falhadas++; return; }
            pendentes.push({ ficheiro: f, ui: linha(f.name) });
        });
        resumo.textContent = '';
        if (!aEnviar) seguinte();
    }

    // Reduz (e regrava em JPEG) quando a fotografia é grande, tem um lado maior do que MAX_LADO ou um
    // formato que o servidor não aceita pelo nome. Um GIF fica como está (pode ser animado).
    function preparar(f) {
        var nomeOk = aceites.test(f.name);
        if (/gif$/i.test(f.type) || !window.createImageBitmap) return Promise.resolve({ blob: f, nome: f.name });
        return createImageBitmap(f).then(function (bmp) {
            var lado = Math.max(bmp.width, bmp.height);
            if (lado <= MAX_LADO && f.size <= MAX_BYTES && nomeOk) { bmp.close && bmp.close(); return { blob: f, nome: f.name }; }
            var esc = Math.min(1, MAX_LADO / lado);
            var c = document.createElement('canvas');
            c.width = Math.round(bmp.width * esc); c.height = Math.round(bmp.height * esc);
            var ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);   // PNG com transparência → fundo branco
            ctx.drawImage(bmp, 0, 0, c.width, c.height);
            bmp.close && bmp.close();
            return new Promise(function (ok) { c.toBlob(function (b) { ok(b); }, 'image/jpeg', QUALIDADE); })
                .then(function (b) {
                    if (!b) return { blob: f, nome: f.name };
                    if (b.size >= f.size && nomeOk) return { blob: f, nome: f.name };   // ficou maior: vai a original
                    return { blob: b, nome: f.name.replace(/\.[^.]+$/, '') + '.jpg' };
                });
        }).catch(function () { return { blob: f, nome: f.name }; });   // não deu para abrir (HEIC no Chrome…): vai como está
    }

    function seguinte() {
        var item = pendentes.shift();
        if (!item) { aEnviar = false; terminar(); return; }
        aEnviar = true;
        var ui = item.ui;
        ui.estado.textContent = 'A preparar…';
        preparar(item.ficheiro).then(function (p) {
            var d = new FormData();
            d.append('acao', 'enviar');
            d.append('nome', p.nome);
            d.append('foto', p.blob, p.nome);
            var x = new XMLHttpRequest();
            x.open('POST', url);
            x.upload.onprogress = function (ev) {
                if (!ev.lengthComputable) return;
                var pc = Math.round(ev.loaded / ev.total * 100);
                ui.barra.value = pc; ui.estado.textContent = pc < 100 ? pc + '%' : 'A guardar…';
            };
            x.onload = function () {
                var j = null; try { j = JSON.parse(x.responseText); } catch (er) {}
                if (x.status === 200 && j && j.ok) { enviadas++; ui.barra.value = 100; ui.li.classList.add('is-feito'); ui.estado.textContent = 'Enviada'; }
                else {
                    falhadas++; ui.li.classList.add('is-erro');
                    ui.estado.textContent = x.status === 413 ? 'É grande demais para o servidor' : ((j && j.erro) || 'Não foi possível enviar (erro ' + x.status + ')');
                }
                seguinte();
            };
            x.onerror = function () { falhadas++; ui.li.classList.add('is-erro'); ui.estado.textContent = 'Sem ligação. Tente de novo.'; seguinte(); };
            x.send(d);
        });
    }
    function terminar() {
        if (!falhadas && enviadas) {
            resumo.textContent = (enviadas === 1 ? '1 fotografia enviada' : enviadas + ' fotografias enviadas') + '. A mostrar no álbum…';
            setTimeout(function () { location.href = url + '&ok=enviadas&n=' + enviadas + '#fotografias'; }, 700);
            return;
        }
        resumo.textContent = (enviadas === 1 ? '1 enviada' : enviadas + ' enviadas') + ', ' + (falhadas === 1 ? '1 falhou' : falhadas + ' falharam') + '.';
        if (enviadas) {
            var b = document.createElement('a'); b.href = url + '&ok=enviadas&n=' + enviadas + '#fotografias'; b.className = 'adm-botao adm-botao--suave'; b.style.marginLeft = '10px';
            b.textContent = 'Ver as fotografias enviadas';
            resumo.appendChild(b);
        }
        enviadas = 0; falhadas = 0;
    }

    input.addEventListener('change', function () { if (input.files && input.files.length) { acrescentar(input.files); input.value = ''; } });
    ['dragenter', 'dragover'].forEach(function (t) {
        zona.addEventListener(t, function (e) { e.preventDefault(); zona.classList.add('is-por-cima'); });
    });
    ['dragleave', 'drop'].forEach(function (t) {
        zona.addEventListener(t, function (e) { e.preventDefault(); if (t === 'drop' || !zona.contains(e.relatedTarget)) zona.classList.remove('is-por-cima'); });
    });
    zona.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.files.length) acrescentar(e.dataTransfer.files); });
    // largar fora da zona não abre a fotografia no browser (perdia-se o que estava por guardar)
    window.addEventListener('dragover', function (e) { e.preventDefault(); });
    window.addEventListener('drop', function (e) { if (!zona.contains(e.target)) e.preventDefault(); });
})();
