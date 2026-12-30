<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Payment\PaymentReconciliationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Réconciliation manuelle des paiements en attente (idempotente).
 */
#[AsCommand(name: 'app:payments:reconcile', description: 'Réconcilie les paiements en attente auprès de MTN MoMo')]
final class ReconcilePaymentsCommand extends Command
{
    public function __construct(
        private readonly PaymentReconciliationService $reconciliation,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Nombre maximum d’intentions à traiter', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = max(1, (int) $input->getOption('limit'));

        $stats = $this->reconciliation->reconcile($limit);

        $io->success(sprintf(
            'Réconciliation terminée : %d traité(s), %d confirmé(s), %d déjà confirmé(s), %d en attente, %d échoué(s), %d expiré(s), %d anomalie(s), %d erreur(s).',
            $stats['processed'],
            $stats['confirmed'],
            $stats['already_confirmed'],
            $stats['pending'],
            $stats['failed'],
            $stats['expired'],
            $stats['anomalies'],
            $stats['errors'],
        ));

        return Command::SUCCESS;
    }
}
