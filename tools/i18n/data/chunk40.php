<?php
/**
 * Amazon Marketplace Pro
 *
 * NOTICE OF LICENCE
 *
 * This software is commercial and licensed, not sold. The licence is
 * bundled with this package in the file LICENSE.txt. Redistribution,
 * resale and publication of the source are prohibited.
 *
 *  @author    IntelliPresta
 *  @copyright 2026 IntelliPresta
 *  @license   Proprietary. See LICENSE.txt - redistribution prohibited.
 */

/**
 * 1.7.2: letters without a tracking number, orders PrestaShop refuses.
 */
return array(

'No tracking number' => array('fr' => 'Sans numéro de suivi', 'es' => 'Sin número de seguimiento', 'de' => 'Ohne Sendungsnummer', 'it' => 'Senza numero di tracking', 'pl' => 'Bez numeru śledzenia'),
'Tick "No tracking number" for carriers that never give one, such as letters. Their orders are then reported to Amazon as soon as they reach the Shipped status.' => array('fr' => 'Cochez « Sans numéro de suivi » pour les transporteurs qui n\'en fournissent jamais, par exemple pour les lettres. Leurs commandes sont alors signalées à Amazon dès qu\'elles passent au statut Expédié.', 'es' => 'Marca «Sin número de seguimiento» en los transportistas que nunca lo dan, por ejemplo las cartas. Sus pedidos se comunican entonces a Amazon en cuanto pasan al estado Enviado.', 'de' => 'Setzen Sie bei Versanddiensten, die nie eine Sendungsnummer vergeben (z. B. Briefe), das Häkchen bei „Ohne Sendungsnummer“. Ihre Bestellungen werden dann an Amazon gemeldet, sobald sie den Status Versand erreichen.', 'it' => 'Spunta "Senza numero di tracking" per i corrieri che non lo forniscono mai, ad esempio le lettere. I loro ordini vengono allora comunicati ad Amazon non appena passano allo stato Spedito.', 'pl' => 'Zaznacz „Bez numeru śledzenia” przy przewoźnikach, którzy nigdy go nie podają, np. przy listach. Ich zamówienia są wtedy zgłaszane do Amazon, gdy tylko otrzymają status Wysłane.'),
'PrestaShop order #%1$d was created but is incomplete: %2$s' => array('fr' => 'La commande PrestaShop n° %1$d a été créée mais est incomplète : %2$s', 'es' => 'El pedido de PrestaShop n.º %1$d se ha creado, pero está incompleto: %2$s', 'de' => 'Die PrestaShop-Bestellung #%1$d wurde angelegt, ist aber unvollständig: %2$s', 'it' => 'L\'ordine PrestaShop #%1$d è stato creato ma è incompleto: %2$s', 'pl' => 'Zamówienie PrestaShop #%1$d zostało utworzone, ale jest niekompletne: %2$s'),
'%s: the product no longer exists in PrestaShop' => array('fr' => '%s : le produit n\'existe plus dans PrestaShop', 'es' => '%s: el producto ya no existe en PrestaShop', 'de' => '%s: Der Artikel existiert in PrestaShop nicht mehr', 'it' => '%s: il prodotto non esiste più in PrestaShop', 'pl' => '%s: produkt nie istnieje już w PrestaShop'),

);
