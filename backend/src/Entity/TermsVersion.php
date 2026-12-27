<?php

namespace App\Entity;

use App\Repository\TermsVersionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TermsVersionRepository::class)]
#[ORM\Table(name: 'terms_versions')]
#[ORM\UniqueConstraint(name: 'uniq_terms_versions_version', columns: ['version'])]
#[ORM\Index(name: 'idx_terms_versions_effective_at', columns: ['effective_at'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['version'], message: 'Une version des CGU avec ce numéro existe déjà.')]
class TermsVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Le numéro de version est obligatoire.')]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9._-]{1,50}$/', message: 'Le numéro de version ne peut contenir que lettres, chiffres, points, tirets et soulignés.')]
    private string $version = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le contenu des CGU est obligatoire.')]
    private string $content = '';

    #[ORM\Column(length: 64)]
    private string $contentHash = '';

    #[ORM\Column]
    private \DateTimeImmutable $effectiveAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    public function __construct()
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->createdAt = $now;
        $this->effectiveAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): static
    {
        if (null !== $this->id) {
            throw new \LogicException('Une version des CGU publiée est immuable.');
        }
        $this->version = trim($version);

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        if (null !== $this->id) {
            throw new \LogicException('Une version des CGU publiée est immuable.');
        }
        $this->content = $content;

        return $this;
    }

    public function getContentHash(): string
    {
        return $this->contentHash;
    }

    public function getEffectiveAt(): \DateTimeImmutable
    {
        return $this->effectiveAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    /**
     * Publie la version immédiatement : le hash SHA-256 est calculé sur le
     * contenu exact stocké et la date d'effet est fixée en UTC.
     */
    public function finalizePublication(\DateTimeImmutable $effectiveAt, ?User $createdBy = null): static
    {
        if ('' === trim($this->version)) {
            throw new \InvalidArgumentException('Le numéro de version est obligatoire.');
        }
        if ('' === trim($this->content)) {
            throw new \InvalidArgumentException('Le contenu des CGU est obligatoire.');
        }

        $this->contentHash = hash('sha256', $this->content);
        $this->effectiveAt = $effectiveAt;
        $this->createdBy = $createdBy;

        return $this;
    }

    #[ORM\PreUpdate]
    public function forbidUpdate(): void
    {
        throw new \LogicException('Une version des CGU publiée est immuable.');
    }

    #[ORM\PreRemove]
    public function forbidRemoval(): void
    {
        throw new \LogicException('Une version des CGU publiée ne peut pas être supprimée.');
    }
}
