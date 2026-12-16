/* «Usar foto existente» (16/12/2026): ao lado de cada campo de imagem do backoffice (notícias, eventos,
   slider, pontos, associações…) aparece um botão que abre as fotografias que o site já tem
   (imagens_existentes.php). A escolhida é posta no campo como se viesse do computador, por isso o
   formulário trata-a como sempre e guarda a sua própria cópia. Num campo «múltiplo» podem escolher-se várias.
   Não aparece nos campos «logo» nem num <input type="file" data-sem-existente>. */
(function () {
    'use strict';
    try { new DataTransfer(); } catch (e) { return; }   // browser sem DataTransfer: fica só o «Escolher ficheiro»
    var campos = [].slice.call(document.querySelectorAll('.admin-main input[type=file]')).filter(function (i) {
        // logótipos não se escolhem entre fotografias
        return !i.hidden && i.dataset.semExistente === undefined && i.name !== 'logo' && /image/.test(i.getAttribute('accept') || '');
    });
    if (!campos.length) return;

    var lista = null, aCarregar = null, campoAtual = null, botaoAtual = null, escolhidas = [];
    var POR_PAGINA = 60, filtro = '', texto = '', mostrar = POR_PAGINA;

    function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
    function icone(n) { var i = el('i', 'bi ' + n); i.setAttribute('aria-hidden', 'true'); return i; }
    function semAcentos(s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }

    /* ---------- janela ---------- */
    var d = el('dialog', 'ei-janela');
    d.setAttribute('aria-labelledby', 'eiTitulo');
    var cab = el('div', 'ei-cab');
    var h = el('h2', null, 'Escolher uma fotografia do site'); h.id = 'eiTitulo';
    var fechar = el('button', 'ei-fechar'); fechar.type = 'button'; fechar.setAttribute('aria-label', 'Fechar'); fechar.appendChild(icone('bi-x-lg'));
    cab.appendChild(h); cab.appendChild(fechar);
    var barra = el('div', 'ei-barra');
    var procLabel = el('label', 'ei-procurar');
    procLabel.appendChild(icone('bi-search'));
    var proc = el('input'); proc.type = 'search'; proc.id = 'eiProcurar'; proc.placeholder = 'Procurar pelo nome'; proc.setAttribute('aria-label', 'Procurar fotografias pelo nome');
    procLabel.appendChild(proc);
    var filtros = el('div', 'ei-filtros'); filtros.setAttribute('role', 'group'); filtros.setAttribute('aria-label', 'De onde vêm as fotografias');
    barra.appendChild(procLabel); barra.appendChild(filtros);
    var estado = el('p', 'ei-estado'); estado.setAttribute('role', 'status');
    var grelha = el('div', 'ei-grelha');
    var mais = el('button', 'adm-botao adm-botao--suave ei-mais', 'Mostrar mais'); mais.type = 'button'; mais.hidden = true;
    var rodape = el('div', 'ei-rodape');
    var contaSel = el('span', 'ei-conta');
    var usar = el('button', 'adm-botao ei-usar', 'Usar as fotografias escolhidas'); usar.type = 'button';
    rodape.appendChild(contaSel); rodape.appendChild(usar);
    d.appendChild(cab); d.appendChild(barra); d.appendChild(estado); d.appendChild(grelha); d.appendChild(mais); d.appendChild(rodape);
    document.body.appendChild(d);

    function carregar() {
        if (lista) return Promise.resolve(lista);
        if (aCarregar) return aCarregar;
        estado.textContent = 'A carregar as fotografias do site…';
        aCarregar = fetch('imagens_existentes.php', { credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (j) { lista = j; desenharFiltros(); return j; })
            .catch(function () { aCarregar = null; estado.textContent = 'Não foi possível carregar as fotografias. Feche e tente de novo.'; throw new Error(); });
        return aCarregar;
    }
    function desenharFiltros() {
        filtros.textContent = '';
        var todas = [''].concat(lista.origens);
        todas.forEach(function (o) {
            var n = o ? lista.fotos.filter(function (f) { return f.o === o; }).length : lista.fotos.length;
            var b = el('button', 'ei-filtro', (o || 'Todas') + ' (' + n + ')'); b.type = 'button'; b.dataset.origem = o;
            b.setAttribute('aria-pressed', o === filtro ? 'true' : 'false');
            filtros.appendChild(b);
        });
    }
    function filtradas() {
        var t = semAcentos(texto);
        return lista.fotos.filter(function (f) { return (!filtro || f.o === filtro) && (!t || semAcentos(f.l + ' ' + f.o).indexOf(t) !== -1); });
    }
    function desenhar() {
        if (!lista) return;
        var fs = filtradas();
        grelha.textContent = '';
        fs.slice(0, mostrar).forEach(function (f) {
            var b = el('button', 'ei-foto'); b.type = 'button'; b.dataset.u = f.u;
            b.setAttribute('aria-label', f.l + ' (' + f.o + ')');
            if (campoAtual && campoAtual.multiple) b.setAttribute('aria-pressed', escolhidas.indexOf(f.u) !== -1 ? 'true' : 'false');
            var img = el('img'); img.alt = ''; img.loading = 'lazy'; img.decoding = 'async';
            img.onerror = function () { if (img.getAttribute('src') !== f.u) img.src = f.u; };   // sem miniatura: o original
            img.src = f.m || f.u;
            var leg = el('span', 'ei-leg', f.l);
            var orig = el('small', null, f.o);
            b.appendChild(img); b.appendChild(leg); b.appendChild(orig);
            grelha.appendChild(b);
        });
        estado.textContent = fs.length ? (fs.length === 1 ? '1 fotografia' : fs.length + ' fotografias') : 'Nenhuma fotografia com esse nome.';
        mais.hidden = fs.length <= mostrar;
        atualizarRodape();
    }
    function atualizarRodape() {
        var multi = campoAtual && campoAtual.multiple;
        rodape.hidden = !multi;
        contaSel.textContent = escolhidas.length ? (escolhidas.length === 1 ? '1 escolhida' : escolhidas.length + ' escolhidas') : 'Escolha uma ou mais fotografias';
        usar.disabled = !escolhidas.length;
    }

    function abrir(campo, botao) {
        campoAtual = campo; botaoAtual = botao; escolhidas = []; filtro = ''; texto = ''; proc.value = ''; mostrar = POR_PAGINA;
        h.textContent = campo.multiple ? 'Escolher fotografias do site' : 'Escolher uma fotografia do site';
        if (d.showModal) d.showModal(); else d.setAttribute('open', '');
        document.body.classList.add('ei-aberta');
        proc.focus();
        carregar().then(function () { desenharFiltros(); desenhar(); }).catch(function () {});
    }
    function fecharJanela() { if (d.open) d.close(); }
    d.addEventListener('close', function () { document.body.classList.remove('ei-aberta'); if (botaoAtual) botaoAtual.focus(); });
    fechar.addEventListener('click', fecharJanela);
    d.addEventListener('click', function (e) { if (e.target === d) fecharJanela(); });   // clicar fora da janela
    proc.addEventListener('input', function () { texto = proc.value; mostrar = POR_PAGINA; desenhar(); });
    filtros.addEventListener('click', function (e) {
        var b = e.target.closest('.ei-filtro'); if (!b) return;
        filtro = b.dataset.origem; mostrar = POR_PAGINA;
        [].forEach.call(filtros.children, function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        desenhar();
    });
    mais.addEventListener('click', function () { mostrar += POR_PAGINA; desenhar(); });
    grelha.addEventListener('click', function (e) {
        var b = e.target.closest('.ei-foto'); if (!b) return;
        if (campoAtual.multiple) {
            var i = escolhidas.indexOf(b.dataset.u);
            if (i === -1) escolhidas.push(b.dataset.u); else escolhidas.splice(i, 1);
            b.setAttribute('aria-pressed', i === -1 ? 'true' : 'false');
            atualizarRodape();
        } else {
            aplicar([b.dataset.u]);
        }
    });
    usar.addEventListener('click', function () { aplicar(escolhidas.slice()); });

    /* ---------- pôr a(s) fotografia(s) no campo ---------- */
    function ficheiroDe(u) {
        return fetch(u, { credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) throw new Error();
            return r.blob().then(function (b) {
                var nome = decodeURIComponent(u.split('/').pop().split('?')[0]);
                var ext = (nome.split('.').pop() || '').toLowerCase();
                var tipo = b.type || ({ jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp', gif: 'image/gif' })[ext] || '';
                return new File([b], nome, { type: tipo });
            });
        });
    }
    function aplicar(urls) {
        if (!urls.length) return;
        var campo = campoAtual;
        estado.textContent = 'A preparar…';
        usar.disabled = true;
        Promise.all(urls.map(ficheiroDe)).then(function (fs) {
            var dt = new DataTransfer();
            if (campo.multiple && campo.files) [].forEach.call(campo.files, function (f) { dt.items.add(f); });
            fs.forEach(function (f) { dt.items.add(f); });
            campo.files = dt.files;
            campo._eiPorNos = true;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
            campo._eiPorNos = false;
            resumir(campo, urls);
            fecharJanela();
        }).catch(function () { estado.textContent = 'Não foi possível usar esta fotografia. Tente outra.'; usar.disabled = false; });
    }
    // Resumo ao lado do campo: miniatura + «Tirar». Se o próprio formulário já tratou o ficheiro (a página do
    // álbum envia-o logo), o campo fica vazio e não há resumo.
    function resumir(campo, urls) {
        var r = campo._eiResumo;
        r.textContent = '';
        if (!campo.files || !campo.files.length) { r.hidden = true; return; }
        r.appendChild(icone('bi-check-circle-fill'));
        r.appendChild(el('span', null, urls.length === 1 ? 'Fotografia do site escolhida' : urls.length + ' fotografias do site escolhidas'));
        var t = el('button', 'ei-tirar', 'Tirar'); t.type = 'button';
        t.addEventListener('click', function () {
            campo.files = new DataTransfer().files;
            campo.dispatchEvent(new Event('change', { bubbles: true }));
            r.hidden = true;
        });
        r.appendChild(t);
        r.hidden = false;
    }

    campos.forEach(function (campo) {
        var linha = el('div', 'ei-linha');
        var b = el('button', 'adm-botao adm-botao--suave ei-abrir'); b.type = 'button';
        b.appendChild(icone('bi-images')); b.appendChild(document.createTextNode(campo.multiple ? ' Usar fotos existentes' : ' Usar foto existente'));
        b.setAttribute('aria-haspopup', 'dialog');
        var r = el('div', 'ei-resumo'); r.hidden = true; r.setAttribute('role', 'status');
        campo._eiResumo = r;
        linha.appendChild(b); linha.appendChild(r);
        campo.insertAdjacentElement('afterend', linha);
        b.addEventListener('click', function () { abrir(campo, b); });
        // escolher um ficheiro do computador tira o resumo da fotografia do site
        campo.addEventListener('change', function () { if (!campo._eiPorNos) r.hidden = true; });
    });
})();
