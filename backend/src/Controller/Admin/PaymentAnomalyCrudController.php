<?php

namespace App\Controller\Admin;

use App\Entity\PaymentAnomaly;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CodeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Confirmations mises en quarantaine sans crédit automatique (D-038).
 * Lecture seule en phase 3 ; traitement (remboursement/décision tracée)
 * en phase 6.
 */
final class PaymentAnomalyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return PaymentAnomaly::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Anomalie de paiement')
            ->setEntityLabelInPlural('Anomalies de paiement')
            ->setDefaultSort(['id' => 'DESC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Anomalies de paiement')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail de l’anomalie');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->onlyOnIndex(),
            TextField::new('reasonCode', 'Motif'),
            TextField::new('status', 'Statut'),
            TextField::new('provider', 'Fournisseur'),
            TextField::new('amount', 'Montant concerné'),
            TextField::new('currency', 'Devise'),
            TextField::new('externalReference', 'Référence externe'),
            TextField::new('providerTransactionId', 'Transaction fournisseur'),
            AssociationField::new('card', 'Carte'),
            AssociationField::new('payment', 'Paiement'),
            AssociationField::new('paymentIntent', 'Intention'),
            AssociationField::new('webhookEvent', 'Événement webhook'),
            CodeField::new('details', 'Détails')->onlyOnDetail(),
            DateTimeField::new('createdAt', 'Détectée le')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
        ];
    }
}
