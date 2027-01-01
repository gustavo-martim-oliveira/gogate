<?php

return [
    'title' => 'Slack Notifications',
    'description' => 'Receive GoGate operational alerts in Slack asynchronously via the Laravel queue.',
    'configuration' => 'Configuration',
    'enabled' => 'Slack integration enabled',
    'webhook_url' => 'Incoming Webhook URL',
    'webhook_encrypted_hint' => 'Encrypted at rest. The full URL is never displayed again.',
    'min_severity' => 'Minimum severity',
    'throttle_seconds' => 'Flood protection window (s)',
    'categories' => 'Event categories',
    'send_test' => 'Send test',
    'saved' => 'Slack settings saved successfully.',
    'configure_first' => 'Enable the integration and configure a valid Webhook URL before sending a test.',
    'test_dispatched' => 'Test notification queued for delivery.',
    'recent_deliveries' => 'Recent deliveries',
    'no_deliveries' => 'No deliveries recorded yet.',
    'event' => 'Event',
    'error' => 'Error',
    'date' => 'Date',
];
