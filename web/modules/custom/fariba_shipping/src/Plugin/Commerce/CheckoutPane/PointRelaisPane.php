<?php

namespace Drupal\fariba_shipping\Plugin\Commerce\CheckoutPane;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_checkout\Attribute\CommerceCheckoutPane;
use Drupal\commerce_checkout\Plugin\Commerce\CheckoutPane\CheckoutPaneBase;

/**
 * Volet de checkout : choix du point relais Colissimo.
 *
 * Solution provisoire sans contrat Colissimo Entreprise : le client
 * indique lui-même son point relais (lien vers l'annuaire public
 * La Poste). À remplacer par le widget officiel Colissimo lorsque des
 * identifiants API seront disponibles.
 */
#[CommerceCheckoutPane(
  id: 'fariba_point_relais',
  label: new TranslatableMarkup('Choix du point relais'),
  admin_description: new TranslatableMarkup("Demande au client d'indiquer son point relais lorsque la livraison Colissimo point relais est sélectionnée."),
  default_step: 'review',
  wrapper_element: 'fieldset',
)]
class PointRelaisPane extends CheckoutPaneBase {

  /**
   * {@inheritdoc}
   */
  public function isVisible() {
    return $this->order->hasField('field_point_relais') && $this->hasRelayShipment();
  }

  /**
   * Détermine si la commande contient une expédition en point relais.
   */
  protected function hasRelayShipment(): bool {
    if (!$this->order->hasField('shipments')) {
      return FALSE;
    }
    foreach ($this->order->get('shipments')->referencedEntities() as $shipment) {
      $method = $shipment->getShippingMethod();
      if ($method && $method->getPlugin()->getPluginId() === 'colissimo_relais') {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneForm(array $pane_form, FormStateInterface $form_state, array &$complete_form) {
    $pane_form['point_relais'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Votre point relais'),
      '#description' => $this->t('Indiquez le nom et l\'adresse du point relais ou du bureau de poste où vous souhaitez retirer votre colis. <a href=":url" target="_blank" rel="noopener">Trouver un point relais près de chez vous</a>.', [
        ':url' => 'https://www.laposte.fr/outils/trouver-un-bureau-de-poste',
      ]),
      '#default_value' => $this->order->get('field_point_relais')->value,
      '#required' => TRUE,
      '#rows' => 3,
    ];

    return $pane_form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitPaneForm(array &$pane_form, FormStateInterface $form_state, array &$complete_form) {
    $values = $form_state->getValue($pane_form['#parents']);
    $this->order->set('field_point_relais', $values['point_relais']);
  }

  /**
   * {@inheritdoc}
   */
  public function buildPaneSummary() {
    $value = $this->order->get('field_point_relais')->value;
    if ($value) {
      return [
        '#markup' => $this->t('Point relais : @value', ['@value' => $value]),
      ];
    }
    return [];
  }

}
