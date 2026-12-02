<?php

namespace Drupal\commerce_product;

use Drupal\commerce_product\Entity\ProductAttributeInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;

class ProductVariationAttributeMapper implements ProductVariationAttributeMapperInterface {

  /**
   * Constructs a new ProductVariationAttributeMapper object.
   *
   * @param \Drupal\commerce_product\ProductAttributeFieldManagerInterface $attributeFieldManager
   *   The attribute field manager.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entityRepository
   *   The entity repository.
   */
  public function __construct(
    protected ProductAttributeFieldManagerInterface $attributeFieldManager,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityRepositoryInterface $entityRepository,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function selectVariation(array $variations, array $attribute_values = []) {
    // Read each variation's attribute values once. A variation without one of
    // the given attribute fields doesn't match it.
    $variation_values = [];
    foreach ($variations as $key => $variation) {
      $variation_values[$key] = $variation->getAttributeValueIds();
    }
    // Select the first variation that matches the most attribute values.
    // Start with all attribute values, reduce them by 1 until a match is found.
    while (!empty($attribute_values)) {
      foreach ($variations as $key => $variation) {
        foreach ($attribute_values as $field_name => $attribute_value_id) {
          if (($variation_values[$key][$field_name] ?? NULL) != $attribute_value_id) {
            continue 2;
          }
        }
        return $variation;
      }
      array_pop($attribute_values);
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function prepareAttributes(ProductVariationInterface $selected_variation, array $variations) {
    $attributes = [];
    $field_definitions = $this->attributeFieldManager->getFieldDefinitions($selected_variation->bundle());
    $field_map = $this->attributeFieldManager->getFieldMap($selected_variation->bundle());
    $field_names = array_column($field_map, 'field_name');
    $attribute_ids = array_column($field_map, 'attribute_id');
    $index = 0;
    $attribute_storage = $this->entityTypeManager->getStorage('commerce_product_attribute');
    // Read each variation's attribute values once. Reading them inside the
    // loop below is quadratic in the number of attributes, which gets slow
    // for variation types with dozens of attributes. Keying by object ID is
    // safe because $variations keeps every object alive for this whole call
    // and the callbacks below don't outlive it.
    $selected_values = $selected_variation->getAttributeValueIds();
    $variation_values = [];
    foreach ($variations as $variation) {
      $variation_values[spl_object_id($variation)] = $variation->getAttributeValueIds();
    }
    foreach ($field_names as $field_name) {
      $field = $field_definitions[$field_name];
      /** @var \Drupal\commerce_product\Entity\ProductAttributeInterface $attribute */
      $attribute = $attribute_storage->load($attribute_ids[$index]);
      if (!$attribute instanceof ProductAttributeInterface) {
        continue;
      }
      // Make sure we have translation for attribute.
      $attribute = $this->entityRepository->getTranslationFromContext($attribute, $selected_variation->language()->getId());

      $definition = [
        'id' => $attribute->id(),
        'label' => $attribute->label(),
        'element_type' => $attribute->getElementType(),
        'required' => $field->isRequired(),
      ];
      // The first attribute gets all values. Every next attribute gets only
      // the values from variations matching the previous attribute value.
      // For 'Color' and 'Size' attributes that means getting the colors of all
      // variations, but only the sizes of variations with the selected color.
      $callback = NULL;
      if ($index > 0) {
        $index_limit = $index - 1;
        // Get all previous field values.
        $previous_variation_field_values = [];
        for ($i = 0; $i <= $index_limit; $i++) {
          $previous_variation_field_values[$field_names[$i]] = $selected_values[$field_names[$i]] ?? NULL;
        }

        $callback = function (ProductVariationInterface $variation) use ($previous_variation_field_values, $variation_values) {
          $values = $variation_values[spl_object_id($variation)] ?? $variation->getAttributeValueIds();
          foreach ($previous_variation_field_values as $previous_field_name => $previous_field_value) {
            if (($values[$previous_field_name] ?? NULL) != $previous_field_value) {
              return FALSE;
            }
          }
          return TRUE;
        };
      }
      $definition['values'] = $this->getAttributeValues($variations, $field_name, $callback);
      // Return the attribute only if it has at least one value.
      if (!empty($definition['values'])) {
        $attributes[$field_name] = new PreparedAttribute($definition);
      }

      $index++;
    }

    return $attributes;
  }

  /**
   * Gets the attribute values of a given set of variations.
   *
   * @param \Drupal\commerce_product\Entity\ProductVariationInterface[] $variations
   *   The variations.
   * @param string $field_name
   *   The field name of the attribute.
   * @param callable|null $callback
   *   An optional callback to use for filtering the list.
   *
   * @return array[]
   *   The attribute values, keyed by attribute ID.
   */
  protected function getAttributeValues(array $variations, $field_name, ?callable $callback = NULL) {
    $values = [];
    foreach ($variations as $variation) {
      if (!$variation->hasField($field_name)) {
        continue;
      }
      if (is_null($callback) || call_user_func($callback, $variation)) {
        $attribute_value = $variation->getAttributeValue($field_name);
        if ($attribute_value) {
          $values[$attribute_value->id()] = $attribute_value->label();
        }
        else {
          $values['_none'] = '';
        }
      }
    }

    return $values;
  }

}
