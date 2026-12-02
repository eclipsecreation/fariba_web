<?php

namespace Drupal\fariba_shipping\Plugin\Commerce\ShippingMethod;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_shipping\Attribute\CommerceShippingMethod;

/**
 * Méthode d'expédition Colissimo point relais, tarifée au poids.
 *
 * Identique à Colissimo domicile mais avec sa propre grille tarifaire
 * et un identifiant de plugin distinct, ce qui permet au volet checkout
 * "Choix du point relais" de détecter cette méthode.
 */
#[CommerceShippingMethod(
  id: 'colissimo_relais',
  label: new TranslatableMarkup('Colissimo point relais (tarif au poids)'),
)]
class ColissimoRelais extends ColissimoPoids {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'rate_label' => 'Colissimo point relais',
      'rate_description' => 'Livraison en point relais ou bureau de poste',
      // Une ligne par palier : "poids_max_kg : prix_eur".
      'grille' => "0.25 : 4.55\n0.5 : 6.45\n0.75 : 7.65\n1 : 8.40\n2 : 9.80\n5 : 15.70\n10 : 23.30\n30 : 33.70",
    ] + parent::defaultConfiguration();
  }

}
