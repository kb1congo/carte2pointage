<?php

declare(strict_types=1);

namespace App\Service\Terms;

use App\Entity\TermsVersion;
use App\Entity\User;
use App\Exception\ApiException;
use App\Repository\TermsVersionRepository;
use Doctrine\ORM\EntityManagerInterface;

final class TermsService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TermsVersionRepository $repository,
    ) {
    }

    public function current(): ?TermsVersion
    {
        return $this->repository->findCurrent(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
    }

    public function publish(string $version, string $content, ?User $createdBy = null): TermsVersion
    {
        $version = trim($version);
        if ('' === $version) {
            throw new \InvalidArgumentException('Le numéro de version est obligatoire.');
        }
        if ('' === trim($content)) {
            throw new \InvalidArgumentException('Le contenu des CGU est obligatoire.');
        }
        if (null !== $this->repository->findOneByVersion($version)) {
            throw new \InvalidArgumentException(sprintf('La version des CGU « %s » existe déjà.', $version));
        }

        $terms = (new TermsVersion())
            ->setVersion($version)
            ->setContent($content);
        $terms->finalizePublication(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), $createdBy);

        $this->entityManager->persist($terms);
        $this->entityManager->flush();

        return $terms;
    }

    public function requireCurrentForAcceptance(?string $acceptedVersion, bool $acceptTerms): TermsVersion
    {
        if (!$acceptTerms || null === $acceptedVersion || '' === trim($acceptedVersion)) {
            throw new ApiException(
                422,
                'Vous devez accepter les conditions générales d’utilisation en vigueur.',
                [],
                'TERMS_NOT_ACCEPTED',
            );
        }

        $current = $this->current();
        if (null === $current) {
            throw new ApiException(
                409,
                'Aucune version des conditions générales d’utilisation n’est publiée.',
                [],
                'TERMS_VERSION_UNAVAILABLE',
            );
        }

        if ($current->getVersion() !== trim($acceptedVersion)) {
            throw new ApiException(
                409,
                'Les conditions générales d’utilisation ont changé. Veuillez accepter la version courante.',
                [
                    'current_version' => $current->getVersion(),
                    'current_terms' => $this->present($current),
                ],
                'TERMS_VERSION_CHANGED',
            );
        }

        return $current;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(TermsVersion $terms): array
    {
        return [
            'id' => $terms->getId(),
            'version' => $terms->getVersion(),
            'content' => $terms->getContent(),
            'content_hash' => $terms->getContentHash(),
            'effective_at' => $terms->getEffectiveAt()->format(\DATE_ATOM),
        ];
    }
}
