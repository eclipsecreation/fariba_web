<?php

namespace Drupal\fariba_tax\Resolver;

use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_tax\Resolver\TaxRateResolverInterface;
use Drupal\commerce_tax\TaxZone;
use Drupal\profile\Entity\ProfileInterface;

/**
 * Résout le taux de TVA à partir du champ 'Taux de TVA' du produit.
 *
 * La valeur du champ field_taux_tva ('reduit' ou 'normal') correspond
 * à l'identifiant du taux dans le type de taxe custom "TVA DOM".
 * Si le champ est absent ou vide, on laisse le résolveur par défaut
 * appliquer le taux par défaut de la zone.
 */
class ProduitTaxRateResolver implements TaxRateResolverInterface {

  /**
   * {@inheritdoc}
   */
  public function resolve(TaxZone $zone, OrderItemInterface $order_item, ProfileInterface $customer_profile) {
    $purchased_entity = $order_item->getPurchasedEntity();
    if (!$purchased_entity instanceof ProductVariationInterface) {
      return NULL;
    }
    $product = $purchased_entity->getProduct();
    if (!$product || !$product->hasField('field_taux_tva') || $product->get('field_taux_tva')->isEmpty()) {
      return NULL;
    }
    $rate_id = $product->get('field_taux_tva')->value;

    return $zone->getRate($rate_id) ?: NULL;
  }

}
