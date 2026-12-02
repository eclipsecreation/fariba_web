<?php

declare(strict_types=1);

namespace Drupal\Tests\commerce\FunctionalJavascript;

use Drupal\commerce\InboxMessage;

/**
 * Tests that inbox messages are marked as read when clicked.
 *
 * @group commerce
 */
class InboxMessageReadTest extends CommerceWebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected function prepareSettings() {
    parent::prepareSettings();
    // Don't fetch the inbox messages from the remote feed on install, the test
    // must not depend on that request.
    $this->writeSettings([
      'settings' => [
        'commerce_dashboard_fetch_inbox_messages' => (object) [
          'value' => FALSE,
          'required' => TRUE,
        ],
      ],
    ]);
  }

  /**
   * Tests that clicking an unread message marks it as read via AJAX.
   */
  public function testMessageMarkedReadOnClick(): void {
    $storage = $this->container->get('commerce.inbox_message_storage');
    $request_time = $this->container->get('datetime.time')->getRequestTime();
    for ($i = 1; $i <= 3; $i++) {
      $storage->save(new InboxMessage("test.$i", "Subject $i", "Message $i", '', '', $request_time - $i, 'unread'));
    }

    $this->drupalGet('admin/commerce');
    $page = $this->getSession()->getPage();
    $assert_session = $this->assertSession();

    // The AJAX library must be loaded, otherwise Drupal.ajax is undefined.
    $this->assertJsCondition('typeof Drupal.ajax === "function"');
    $messages = $storage->loadMultiple();
    $this->assertCount(3, $messages);
    foreach ($messages as $message) {
      $selector = sprintf('[data-message-id="%s"].unread', $message->id);
      $assert_session->elementExists('css', $selector);
    }
    $assert_session->elementTextContains('css', '.inbox-header__unread-text', '3 unread');
    $this->assertEquals(3, $storage->getUnreadCount());

    $first_message_id = $messages[0]->id;
    $page->find('css', sprintf('[data-message-id="%s"]', $first_message_id))->click();

    // The AJAX response swaps the classes and updates the unread counter.
    $assert_session->waitForElement('css', sprintf('[data-message-id="%s"].read', $first_message_id));
    $assert_session->elementExists('css', sprintf('[data-message-id="%s"].opened', $first_message_id));
    $assert_session->elementNotExists('css', sprintf('[data-message-id="%s"].unread', $first_message_id));
    $assert_session->elementTextContains('css', '.inbox-header__unread-text', '2 unread');

    // The state is persisted on the server.
    $this->assertEquals(2, $storage->getUnreadCount());
  }

}
