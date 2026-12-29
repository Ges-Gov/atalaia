-- 103_feriado_municipal_seed — MARCA: o feriado municipal desta freguesia (concelho de Montijo: 29/06), 29/12/2026.
-- Entra na lista «Dias em que a Junta está fechada» (backoffice, Contactos; includes/dias_fechados.php). Corre uma só vez:
-- se a Junta o mudar ou retirar, não volta a aparecer. Se já houver dias na lista, junta-se a eles; se já lá estiver um
-- feriado municipal, não mexe.
INSERT INTO textos_site (chave, valor) VALUES ('atendimento.dias_fechados', '[{"de":"2027-06-29","ate":"2027-06-29","motivo":"Feriado municipal","anual":true}]')
ON DUPLICATE KEY UPDATE valor = IF(valor LIKE '%feriado municipal%' OR RIGHT(valor, 1) <> ']' OR valor = '[]', valor,
    CONCAT(LEFT(valor, CHAR_LENGTH(valor) - 1), ',{"de":"2027-06-29","ate":"2027-06-29","motivo":"Feriado municipal","anual":true}]'));
