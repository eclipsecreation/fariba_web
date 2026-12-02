/**
 * @file
 * Handles the shipping rates recalculation in checkout.
 */
((Drupal, drupalSettings, once) => {
  Drupal.shippingRecalculate = {
    recalculateButtonSelector: '',
    submitButtonSelector: '[id^=edit-actions-next]',
    wrapper: '',
    onChange(element) {
      // Disable the 'Continue to Review' button right away. The change event
      // usually fires, when the customer leaves the field by clicking the
      // button, so the form would otherwise be submitted in parallel to the
      // recalculation below, which then works on an outdated order:
      this.setSubmitButtonDisabled(true);
      const waitForAjaxComplete = (elm) => {
        setTimeout(
          () => {
            // Ensure no ajax request is in progress for the element
            // being updated before triggering the recalculation.
            if (elm.disabled) {
              waitForAjaxComplete(elm);
              return;
            }
            if (Drupal.shippingRecalculate.canRecalculateRates()) {
              Drupal.shippingRecalculate.recalculateRates();
            } else if (!Drupal.shippingRecalculate.isRecalculating()) {
              Drupal.shippingRecalculate.setSubmitButtonDisabled(false);
            }
          },
          100,
          elm,
        );
      };

      waitForAjaxComplete(element);
    },
    init(context) {
      // When a required field value is updated, attempt to trigger the
      // shipping rates recalculation if possible.
      const requiredInputs = document
        .getElementById(this.wrapper)
        .querySelectorAll(
          'input[required], select[required], input[type=checkbox]',
        );
      if (requiredInputs.length) {
        once('shipping-recalculate', requiredInputs, context).forEach(
          (element) => {
            if (!element.getAttribute('name').includes('[shipping_method]')) {
              element.addEventListener('change', (el) => {
                this.onChange(el.target);
              });
            }
          },
        );
      }
    },
    // Determines whether the shipping rates can be recalculated.
    canRecalculateRates() {
      let canRecalculate = true;
      const requiredInputs = document
        .getElementById(this.wrapper)
        .querySelectorAll('input[required], select[required]');
      Array.prototype.forEach.call(requiredInputs, (el) => {
        if (!el.value) {
          canRecalculate = false;
          return false;
        }
      });

      return canRecalculate;
    },
    // Determines whether a recalculation request is in progress. Drupal
    // disables the triggering element while its ajax request is running.
    isRecalculating() {
      const button = document
        .getElementById(this.wrapper)
        .querySelector(this.recalculateButtonSelector);
      return button ? button.disabled : false;
    },
    // Disables or enables the 'Continue to Review' button.
    setSubmitButtonDisabled(disabled) {
      const buttons = document.querySelectorAll(this.submitButtonSelector);
      if (buttons.length) {
        buttons[0].disabled = disabled;
      }
    },
    recalculateRates() {
      // Disable the 'Continue to Review' button while recalculating. It is
      // enabled again, once the form is replaced with the recalculated one.
      this.setSubmitButtonDisabled(true);
      document
        .getElementById(this.wrapper)
        .querySelector(this.recalculateButtonSelector)
        .dispatchEvent(new Event('mousedown'));
    },
  };

  /**
   * Handles the shipping rates recalculation in checkout.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   */
  Drupal.behaviors.shippingRatesRecalculate = {
    attach(context) {
      Drupal.shippingRecalculate.wrapper =
        drupalSettings.commerceShipping.wrapper;
      Drupal.shippingRecalculate.recalculateButtonSelector =
        drupalSettings.commerceShipping.recalculateButtonSelector;
      Drupal.shippingRecalculate.init(context);
    },
  };
})(Drupal, drupalSettings, once);
