<?php

namespace Drupal\state_machine_test\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\views\EntityViewsData;

/**
 * Hook implementations for state_machine_test.
 */
class StateMachineTestHooks {

  /**
   * Implements hook_entity_type_build().
   */
  #[Hook('entity_type_build')]
  public function entityTypeBuild(array &$entity_types) {
    $entity_types['entity_test_with_bundle']->setHandlerClass('views_data', EntityViewsData::class);
    // Added here rather than in hook_entity_type_alter(), so it's available
    // to state_machine's hook_entity_type_alter() implementation.
    $entity_types['entity_test_with_bundle']->setLinkTemplate('state-transition-form', '/entity_test_with_bundle/{entity_test_with_bundle}/{field_name}/{transition_id}');
  }

  /**
   * Implements hook_entity_field_access().
   *
   * Denies editing the state field of entities labelled "Locked".
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess($operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($operation !== 'edit' || $field_definition->getName() !== 'field_state' || !$items) {
      return AccessResult::neutral();
    }
    $entity = $items->getEntity();
    return AccessResult::forbiddenIf($entity->label() === 'Locked')->addCacheableDependency($entity);
  }

}
