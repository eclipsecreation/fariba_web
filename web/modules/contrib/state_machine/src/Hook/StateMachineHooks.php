<?php

namespace Drupal\state_machine\Hook;

use Drupal\field\FieldStorageConfigInterface;
use Drupal\state_machine\Form\StateTransitionConfirmForm;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for state_machine.
 */
class StateMachineHooks {

  /**
   * The field views data provider, NULL before Drupal 11.2 or without Views.
   *
   * @var \Drupal\views\FieldViewsDataProvider|null
   */
  protected $fieldViewsDataProvider;

  /**
   * Constructs a new StateMachineHooks object.
   *
   * @param \Drupal\views\FieldViewsDataProvider|null $field_views_data_provider
   *   The field views data provider, NULL before Drupal 11.2 or without Views.
   */
  public function __construct($field_views_data_provider = NULL) {
    $this->fieldViewsDataProvider = $field_views_data_provider;
  }

  /**
   * Implements hook_field_widget_info_alter().
   */
  #[Hook('field_widget_info_alter')]
  public function fieldWidgetInfoAlter(array &$info) {
    $info['options_select']['field_types'][] = 'state';
  }

  /**
   * Implements hook_field_formatter_info_alter().
   */
  #[Hook('field_formatter_info_alter')]
  public function fieldFormatterInfoAlter(array &$info) {
    $info['list_default']['field_types'][] = 'state';
  }

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entity_types) {
    /** @var \Drupal\Core\Entity\EntityTypeInterface[] $entity_types */
    foreach ($entity_types as $entity_type) {
      // Sets a default state-transition-confirm form class for all entity types
      // defining a "state-transition-form" link template.
      if (!$entity_type->hasLinkTemplate('state-transition-form') || $entity_type->getFormClass('state-transition-confirm')) {
        continue;
      }
      $entity_type->setFormClass('state-transition-confirm', StateTransitionConfirmForm::class);
    }
  }

  /**
   * Implements hook_field_views_data().
   *
   * Views integration for state fields.
   */
  #[Hook('field_views_data')]
  public function fieldViewsData(FieldStorageConfigInterface $field) {
    if ($this->fieldViewsDataProvider) {
      $data = $this->fieldViewsDataProvider->defaultFieldImplementation($field);
    }
    else {
      $deprecated_function = 'views_field_default_views_data';
      $data = $deprecated_function($field);
    }
    $field_name = $field->getName();
    foreach ($data as $table_name => $table_data) {
      $data[$table_name][$field_name . '_value']['filter']['id'] = 'state_machine_state';
    }
    return $data;
  }

}
