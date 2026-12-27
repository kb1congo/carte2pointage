<?php

declare(strict_types=1);

namespace App\Service\Dev;

use App\Service\Card\CardSettingsProvider;
use App\Service\Terms\TermsService;

final class DevDataSeeder
{
    public const DEV_TERMS_VERSION = 'v1';

    public const DEV_TERMS_CONTENT = <<<'TEXT'
Fixture de développement — Contenu provisoire des conditions générales d’utilisation de Carte de Pointage.

Ce texte sert uniquement au développement et aux tests. Il ne doit pas être publié en production : le contenu définitif de la version v1 doit être rédigé et validé avant la mise en production (D-041).
TEXT;

    public function __construct(
        private readonly CardSettingsProvider $settingsProvider,
        private readonly TermsService $termsService,
    ) {
    }

    /**
     * Crée les paramètres par défaut s'ils manquent et une version de CGU de
     * développement si aucune version n'est publiée. Ne supprime jamais rien.
     *
     * @return array{terms_created: bool, terms_version: string}
     */
    public function seed(): array
    {
        $this->settingsProvider->current();

        $terms = $this->termsService->current();
        $termsCreated = false;
        if (null === $terms) {
            $terms = $this->termsService->publish(self::DEV_TERMS_VERSION, self::DEV_TERMS_CONTENT);
            $termsCreated = true;
        }

        return [
            'terms_created' => $termsCreated,
            'terms_version' => $terms->getVersion(),
        ];
    }
}
