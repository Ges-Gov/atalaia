<?php
/**
 * Índice «Nesta página» no topo das páginas longas (Freguesia, História) — Selo da AMA, checklist «Conteúdo» 4.1
 * («as páginas longas têm um índice no topo»), 30/11/2026. CORE: igual em todos os sites.
 *
 * $itens = ['id-da-seccao' => 'Texto da ligação', …] — os de texto vazio ficam de fora (secções sem título ou sem
 * conteúdo); com menos de 2 ligações não se mostra nada. Cada id tem de existir na página.
 * Pastilhas com 44 px de altura (5.2), foco visível e tema escuro. O estilo vai com o primeiro índice da página.
 */
function indicePagina(array $itens): string
{
    $itens = array_filter($itens, fn ($t) => trim((string) $t) !== '');
    if (count($itens) < 2) {
        return '';
    }

    static $estiloEmitido = false;
    $estilo = $estiloEmitido ? '' : '<style>
.indice-pagina{margin:0 0 30px;padding:16px 18px;border-radius:18px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,.05)}
.indice-pagina__titulo{display:block;margin:0 0 10px;font-size:14px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#475569}
.indice-pagina ul{display:flex;flex-wrap:wrap;gap:8px;margin:0;padding:0;list-style:none}
.indice-pagina a{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border-radius:999px;border:1px solid color-mix(in srgb, var(--cor-principal) 28%, #fff);background:color-mix(in srgb, var(--cor-principal) 7%, #fff);color:var(--cor-principal);font-size:16px;font-weight:700;text-decoration:none}
.indice-pagina a:hover{text-decoration:underline}
.indice-pagina a:focus-visible{outline:3px solid var(--cor-principal);outline-offset:2px}
main [id]{scroll-margin-top:110px}
:root[data-tema="escuro"] .indice-pagina{background:var(--escuro-superficie);border-color:var(--escuro-borda);box-shadow:none}
:root[data-tema="escuro"] .indice-pagina__titulo{color:var(--escuro-texto-2)}
:root[data-tema="escuro"] .indice-pagina a{background:transparent;border-color:var(--escuro-borda);color:var(--escuro-texto)}
</style>';
    $estiloEmitido = true;

    $ligacoes = '';
    foreach ($itens as $id => $texto) {
        $ligacoes .= '<li><a href="#' . htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(trim((string) $texto), ENT_QUOTES, 'UTF-8') . '</a></li>';
    }

    return $estilo . '<nav class="indice-pagina" aria-labelledby="indicePaginaTitulo">'
        . '<span class="indice-pagina__titulo" id="indicePaginaTitulo">Nesta página</span>'
        . '<ul>' . $ligacoes . '</ul></nav>';
}
