<?php

namespace Drupal\fariba_shipping\Plugin\Commerce\ShippingMethod;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\commerce_price\Price;
use Drupal\commerce_shipping\Attribute\CommerceShippingMethod;
use Drupal\commerce_shipping\Entity\ShipmentInterface;
use Drupal\commerce_shipping\PackageTypeManagerInterface;
use Drupal\commerce_shipping\Plugin\Commerce\ShippingMethod\ShippingMethodBase;
use Drupal\commerce_shipping\ShippingRate;
use Drupal\commerce_shipping\ShippingService;
use Drupal\state_machine\WorkflowManagerInterface;

/**
 * Méthode d'expédition Colissimo tarifée au poids du colis.
 *
 * La grille tarifaire est configurable dans l'administration de la
 * méthode d'expédition (une ligne par palier : "poids_max_kg : prix").
 */
#[CommerceShippingMethod(
  id: 'colissimo_poids',
  label: new TranslatableMarkup('Colissimo (tarif au poids)'),
)]
class ColissimoPoids extends ShippingMethodBase {

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, PackageTypeManagerInterface $package_type_manager, WorkflowManagerInterface $workflow_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $package_type_manager, $workflow_manager);

    $this->services['default'] = new ShippingService('default', $this->configuration['rate_label']);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'rate_label' => 'Colissimo domicile',
      'rate_description' => '',
      // Une ligne par palier : "poids_max_kg : prix_eur".
      'grille' => "0.25 : 5.25\n0.5 : 7.35\n0.75 : 8.65\n1 : 9.40\n2 : 10.70\n5 : 16.60\n10 : 24.20\n30 : 34.60",
      'services' => ['default'],
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);

    $form['rate_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Libellé affiché au client'),
      '#default_value' => $this->configuration['rate_label'],
      '#required' => TRUE,
    ];
    $form['rate_description'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Description (optionnelle)'),
      '#default_value' => $this->configuration['rate_description'],
    ];
    $form['grille'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Grille tarifaire au poids'),
      '#description' => $this->t('Une ligne par palier au format "poids_max_kg : prix". Exemple : "0.5 : 7.35" signifie jusqu\'à 500 g pour 7,35 €. Au-delà du dernier palier, la méthode n\'est pas proposée.'),
      '#default_value' => $this->configuration['grille'],
      '#rows' => 10,
      '#required' => TRUE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::validateConfigurationForm($form, $form_state);

    $values = $form_state->getValue($form['#parents']);
    if (!static::parseGrille($values['grille'])) {
      $form_state->setError($form['grille'], $this->t('La grille tarifaire est invalide. Utilisez une ligne par palier au format "poids_max_kg : prix".'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);

    if (!$form_state->getErrors()) {
      $values = $form_state->getValue($form['#parents']);
      $this->configuration['rate_label'] = $values['rate_label'];
      $this->configuration['rate_description'] = $values['rate_description'];
      $this->configuration['grille'] = $values['grille'];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function calculateRates(ShipmentInterface $shipment) {
    $weight = $shipment->getWeight();
    if (!$weight) {
      return [];
    }
    $kg = (float) $weight->convert('kg')->getNumber();

    $amount = NULL;
    foreach (static::parseGrille($this->configuration['grille']) as [$poids_max, $prix]) {
      if ($kg <= $poids_max) {
        $amount = $prix;
        break;
      }
    }
    // Poids au-delà du dernier palier : méthode non proposée.
    if ($amount === NULL) {
      return [];
    }

    $currency_code = $shipment->getOrder()->getStore()->getDefaultCurrencyCode();

    return [
      new ShippingRate([
        'shipping_method_id' => $this->parentEntity->id(),
        'service' => $this->services['default'],
        'amount' => new Price(number_format($amount, 2, '.', ''), $currency_code),
        'description' => $this->configuration['rate_description'],
      ]),
    ];
  }

  /**
   * Analyse la grille tarifaire.
   *
   * @param string $grille
   *   Le texte de la grille (une ligne par palier "poids_max_kg : prix").
   *
   * @return array
   *   Liste de paliers [poids_max, prix] triés par poids croissant,
   *   ou tableau vide si la grille est invalide.
   */
  protected static function parseGrille($grille) {
    $paliers = [];
    foreach (preg_split('/\R+/', trim((string) $grille)) as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      $parts = array_map('trim', explode(':', $line));
      if (count($parts) !== 2 || !is_numeric(str_replace(',', '.', $parts[0])) || !is_numeric(str_replace(',', '.', $parts[1]))) {
        return [];
      }
      $paliers[] = [
        (float) str_replace(',', '.', $parts[0]),
        (float) str_replace(',', '.', $parts[1]),
      ];
    }
    usort($paliers, fn($a, $b) => $a[0] <=> $b[0]);

    return $paliers;
  }

}
