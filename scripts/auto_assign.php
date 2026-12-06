<?php
/**
 * Attribution automatique des tickets restés sans technicien.
 *
 * Un ticket ouvert qui n'a pas de technicien depuis plus de N minutes (depuis sa création ou
 * sa dernière escalade ; N = config 'tickets.auto_assign_minutes', 60 par défaut, 0 = désactivé)
 * est attribué au technicien actif le moins chargé dont le niveau couvre le niveau du ticket.
 * Le ticket garde son statut : c'est le technicien, prévenu par e-mail, qui le prend en charge.
 *
 * À planifier toutes les 15 minutes avec cron, par exemple :
 *   * /15 * * * * www-data php /var/www/ticket-tournelle/scripts/auto_assign.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
 *   (sans l'espace entre « * » et « /15 »)
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Notifier;

if (PHP_SAPI !== 'cli') {
    exit('Ce script se lance en ligne de commande.');
}

$minutes = (int) Config::get('tickets.auto_assign_minutes', 0);
if ($minutes <= 0) {
    echo date('Y-m-d H:i:s') . " - attribution automatique désactivée\n";
    exit(0);
}

// D'abord, les tickets restés sur un compte qui ne peut plus les traiter reviennent dans la file
$released = Ticket::releaseUnhandled(null, null);
$assigned = 0;
$waiting  = 0;

foreach (Ticket::unassignedFor($minutes) as $ticket) {
    $technician = User::leastBusyTechnician((int) $ticket['support_level'], (int) $ticket['user_id']);   // jamais le déclarant
    if ($technician === null) {
        $waiting++; // aucun technicien actif de ce niveau : le rappel d'échéance prendra le relais
        continue;
    }
    if (Ticket::assignAutomatically($ticket, (int) $technician['id'], person($technician))) {
        Notifier::technician(Ticket::find((int) $ticket['id']), 'auto_assigned');
        $assigned++;
    }
}

echo date('Y-m-d H:i:s') . " - $released ticket(s) remis dans la file, $assigned attribué(s) automatiquement, $waiting sans technicien disponible\n";
