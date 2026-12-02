<?php
/**
 * Rappel des échéances dépassées.
 *
 * Pour chaque ticket ouvert dont l'échéance (délai visé de sa priorité) est dépassée, un seul
 * e-mail de rappel part : au technicien affecté, ou à l'adresse de l'équipe s'il n'y en a pas.
 * Le rappel est inscrit dans l'historique du ticket, ce qui évite de l'envoyer deux fois.
 *
 * À planifier toutes les 15 minutes avec cron, par exemple :
 *   * /15 * * * * www-data php /var/www/ticket-tournelle/scripts/overdue_reminder.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
 *   (sans l'espace entre « * » et « /15 »)
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Models\History;
use App\Models\Ticket;
use App\Services\Notifier;

if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance en ligne de commande.');
}

$sent = 0;

foreach (Ticket::overdueWithoutReminder() as $ticket) {
    History::add((int) $ticket['id'], null, 'overdue');
    Notifier::overdue($ticket);
    $sent++;
}

echo date('Y-m-d H:i:s') . " - $sent rappel(s) d'échéance envoyé(s)\n";
