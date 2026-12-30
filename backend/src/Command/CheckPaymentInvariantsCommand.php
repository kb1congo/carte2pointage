<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Ledger\LedgerService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Contrôle des invariants comptables (D-038) : écritures équilibrées,
 * soldes de carte, paiements, échéances.
 */
#[AsCommand(name: 'app:payments:check-invariants', description: 'Vérifie les invariants comptables du grand livre et des paiements')]
final class CheckPaymentInvariantsCommand extends Command
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $violations = $this->ledger->checkInvariants();

        if ([] === $violations) {
            $io->success('Tous les invariants comptables sont respectés.');

            return Command::SUCCESS;
        }

        $io->error(sprintf('%d violation(s) détectée(s) :', count($violations)));
        $io->listing($violations);

        return Command::FAILURE;
    }
}
