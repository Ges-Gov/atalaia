<?php
/**
 * robots.txt dinâmico (CORE) — servido em /robots.txt pelo .htaccess, para o endereço do
 * sitemap usar o domínio configurado no admin (o mesmo código serve todos os sites).
 * As áreas privadas ficam fora dos motores de busca. A pasta uploads/ não (29/12/2026): tem as atas e os editais; os
 * anexos privados já respondem 404.
 */
define('SEM_CONTAR_VISITA', true);
require_once __DIR__ . "/includes/config.php";
require_once __DIR__ . "/includes/seo.php";

header('Content-Type: text/plain; charset=UTF-8');

echo "User-agent: *\n";
echo "Allow: /\n";
foreach (['/admin/', '/denuncias-admin/', '/dpo-admin/', '/ajax/', '/api/', '/signage/', '/cache/', '/minha-area.php', '/pedido-detalhe.php', '/area-vogais.php', '/cidadao-login.php', '/cidadao-registo.php', '/recuperar-password.php', '/repor-password.php', '/verificar.php'] as $p) {
    echo "Disallow: $p\n";
}
echo "\nSitemap: " . seoBase() . "/sitemap.xml\n";
