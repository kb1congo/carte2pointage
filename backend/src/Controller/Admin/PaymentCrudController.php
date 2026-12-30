<?php

namespace App\Controller\Admin;

use App\Entity\Payment;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Lecture seule : l'administrateur ne modifie jamais un paiement ni un
 * solde (règle métier) ; la résolution des anomalies arrive en phase 6.
 */
final class PaymentCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Payment::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Paiement')
            ->setEntityLabelInPlural('Paiements')
            ->setDefaultSort(['id' => 'DESC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Paiements')
            ->setPageTitle(Crud::PAGE_DETAIL, 'Détail du paiement');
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
            AssociationField::new('user', 'Client'),
            AssociationField::new('card', 'Carte'),
            TextField::new('status', 'Statut'),
            IntegerField::new('amount', 'Montant (XAF)'),
            TextField::new('currency', 'Devise'),
            TextField::new('providerTransactionId', 'Transaction fournisseur'),
            IntegerField::new('creditAmount', 'Part en solde crédit (XAF)'),
            AssociationField::new('paymentIntent', 'Intention'),
            DateTimeField::new('confirmedAt', 'Confirmé le')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
            DateTimeField::new('createdAt', 'Créé le')
                ->setFormat('dd/MM/yyyy HH:mm')
                ->hideOnForm(),
            AssociationField::new('allocations', 'Imputations')->onlyOnDetail(),
        ];
    }
}
