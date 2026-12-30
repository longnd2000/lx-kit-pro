<?php
/**
 * LX Kit Pro — Payment Transaction & Event Store
 *
 * Keeps full payment transaction history completely independent from WC_Order status.
 * Supports multiple transactions per order and atomic idempotency via UNIQUE event_key.
 * PHP 7.4+ compatible.
 *
 * @package LXKitPro
 */

if (!defined('ABSPATH')) {
    exit;
}

interface LX_Payment_Transaction_Store_Interface
{
    /**
     * Insert a new payment transaction record. Never overwrites existing transactions.
     *
     * @param array $data
     * @return array Created transaction record.
     */
    public function create(array $data);

    /**
     * Find a transaction by its internal transaction_id.
     *
     * @param string $transaction_id
     * @return array|null
     */
    public function find_by_id($transaction_id);

    /**
     * Find a transaction by gateway and gateway_transaction_id.
     *
     * @param string $gateway
     * @param string $gateway_transaction_id
     * @return array|null
     */
    public function find_by_gateway_transaction_id($gateway, $gateway_transaction_id);

    /**
     * List all transactions belonging to an order (newest first or oldest first).
     *
     * @param int    $order_id
     * @param string $order 'ASC'|'DESC'
     * @return array[]
     */
    public function find_by_order_id($order_id, $order = 'DESC');

    /**
     * Update fields on an existing transaction identified by internal transaction_id.
     *
     * @param string $transaction_id
     * @param array  $fields
     * @return array|null Updated transaction record.
     */
    public function update($transaction_id, array $fields);

    /**
     * Check whether a callback/webhook event has already been processed for a gateway.
     *
     * @param string $gateway
     * @param string $event_id
     * @return bool
     */
    public function has_event($gateway, $event_id);

    /**
     * Atomically record a processed event. Returns false if duplicate (gateway + event_id).
     *
     * @param array $event
     * @return bool
     */
    public function record_event(array $event);

    /**
     * Retrieve event audit trail for an order.
     *
     * @param int $order_id
     * @return array[]
     */
    public function get_events_by_order($order_id);

    /**
     * Retrieve event audit trail for a transaction.
     *
     * @param string $transaction_id
     * @return array[]
     */
    public function get_events_by_transaction($transaction_id);

    /**
     * Query transactions with optional filters for admin listing.
     *
     * @param array $args
     * @return array{items: array[], total: int}
     */
    public function query_transactions(array $args = array());
}

/**
 * WordPress $wpdb implementation of LX_Payment_Transaction_Store_Interface.
 */
class LX_Payment_Transaction_Store_WPDB implements LX_Payment_Transaction_Store_Interface
{
    const DB_VERSION        = '1.0.0';
    const DB_VERSION_OPTION = 'lx_payment_db_version';
    const TABLE_TX          = 'lx_payment_transactions';
    const TABLE_EVENTS      = 'lx_payment_events';

    /**
     * Transaction table name with WP prefix.
     *
     * @return string
     */
    public static function tx_table()
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_TX;
    }

    /**
     * Events table name with WP prefix.
     *
     * @return string
     */
    public static function events_table()
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_EVENTS;
    }

    /**
     * Install or upgrade database tables via dbDelta.
     *
     * @return void
     */
    public static function create_tables()
    {
        global $wpdb;
        if (!isset($wpdb) || !method_exists($wpdb, 'get_charset_collate')) {
            return;
        }

        $charset_collate = $wpdb->get_charset_collate();
        $tx_table        = self::tx_table();
        $events_table    = self::events_table();

        $sql_tx = "CREATE TABLE {$tx_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            transaction_id varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            payment_type varchar(20) NOT NULL DEFAULT 'online',
            gateway varchar(50) NOT NULL,
            gateway_transaction_id varchar(128) DEFAULT NULL,
            payment_status varchar(32) NOT NULL DEFAULT 'initiated',
            amount decimal(19,4) NOT NULL DEFAULT 0.0000,
            refunded_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
            currency varchar(10) NOT NULL DEFAULT 'VND',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            paid_at datetime DEFAULT NULL,
            expired_at datetime DEFAULT NULL,
            gateway_response longtext DEFAULT NULL,
            failure_reason text DEFAULT NULL,
            meta_json longtext DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY transaction_id (transaction_id),
            KEY order_id (order_id),
            KEY gateway_tx (gateway, gateway_transaction_id),
            KEY payment_status (payment_status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        $sql_events = "CREATE TABLE {$events_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_key varchar(128) NOT NULL,
            gateway varchar(50) NOT NULL,
            event_id varchar(128) NOT NULL,
            transaction_id varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            event_type varchar(32) NOT NULL DEFAULT 'callback',
            from_status varchar(32) DEFAULT NULL,
            to_status varchar(32) NOT NULL,
            amount decimal(19,4) DEFAULT NULL,
            currency varchar(10) DEFAULT NULL,
            signature_valid tinyint(1) NOT NULL DEFAULT 0,
            source varchar(32) NOT NULL DEFAULT 'webhook',
            payload_json longtext DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY transaction_id (transaction_id),
            KEY order_id (order_id),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql_tx);
        dbDelta($sql_events);

        update_option(self::DB_VERSION_OPTION, self::DB_VERSION, false);
    }

    /**
     * Ensure tables exist when plugin updates without re-activation.
     *
     * @return void
     */
    public static function maybe_install()
    {
        if (get_option(self::DB_VERSION_OPTION, '') !== self::DB_VERSION) {
            self::create_tables();
        }
    }

    /**
     * Build deterministic unique key for idempotency.
     *
     * @param string $gateway
     * @param string $event_id
     * @return string
     */
    public static function make_event_key($gateway, $event_id)
    {
        return hash('sha256', strtolower(trim((string) $gateway)) . '|' . trim((string) $event_id));
    }

    /**
     * Current MySQL timestamp.
     *
     * @return string
     */
    private function now()
    {
        if (function_exists('current_time')) {
            return (string) current_time('mysql');
        }
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * Normalize DB row arrays into typed PHP arrays.
     *
     * @param array|null $row
     * @return array|null
     */
    private function hydrate_tx($row)
    {
        if (!is_array($row) || empty($row)) {
            return null;
        }

        $gateway_response = array();
        if (!empty($row['gateway_response'])) {
            $decoded = json_decode((string) $row['gateway_response'], true);
            $gateway_response = is_array($decoded) ? $decoded : array('raw' => (string) $row['gateway_response']);
        }

        $meta = array();
        if (!empty($row['meta_json'])) {
            $decoded_meta = json_decode((string) $row['meta_json'], true);
            $meta = is_array($decoded_meta) ? $decoded_meta : array();
        }

        return array(
            'id'                     => isset($row['id']) ? (int) $row['id'] : 0,
            'transaction_id'         => (string) $row['transaction_id'],
            'order_id'               => (int) $row['order_id'],
            'payment_type'           => (string) $row['payment_type'],
            'gateway'                => (string) $row['gateway'],
            'gateway_transaction_id' => $row['gateway_transaction_id'] !== null ? (string) $row['gateway_transaction_id'] : '',
            'payment_status'         => (string) $row['payment_status'],
            'amount'                 => (float) $row['amount'],
            'refunded_amount'        => isset($row['refunded_amount']) ? (float) $row['refunded_amount'] : 0.0,
            'currency'               => (string) $row['currency'],
            'created_at'             => (string) $row['created_at'],
            'updated_at'             => (string) $row['updated_at'],
            'paid_at'                => !empty($row['paid_at']) ? (string) $row['paid_at'] : null,
            'expired_at'             => !empty($row['expired_at']) ? (string) $row['expired_at'] : null,
            'gateway_response'       => $gateway_response,
            'failure_reason'         => $row['failure_reason'] !== null ? (string) $row['failure_reason'] : '',
            'meta'                   => $meta,
        );
    }

    /**
     * Hydrate event row.
     *
     * @param array $row
     * @return array
     */
    private function hydrate_event(array $row)
    {
        $payload = array();
        if (!empty($row['payload_json'])) {
            $decoded = json_decode((string) $row['payload_json'], true);
            $payload = is_array($decoded) ? $decoded : array();
        }

        return array(
            'id'              => isset($row['id']) ? (int) $row['id'] : 0,
            'event_key'       => (string) $row['event_key'],
            'gateway'         => (string) $row['gateway'],
            'event_id'        => (string) $row['event_id'],
            'transaction_id'  => (string) $row['transaction_id'],
            'order_id'        => (int) $row['order_id'],
            'event_type'      => (string) $row['event_type'],
            'from_status'     => $row['from_status'] !== null ? (string) $row['from_status'] : null,
            'to_status'       => (string) $row['to_status'],
            'amount'          => $row['amount'] !== null ? (float) $row['amount'] : null,
            'currency'        => $row['currency'] !== null ? (string) $row['currency'] : null,
            'signature_valid' => !empty($row['signature_valid']),
            'source'          => (string) $row['source'],
            'payload'         => $payload,
            'created_at'      => (string) $row['created_at'],
        );
    }

    /**
     * {@inheritdoc}
     */
    public function create(array $data)
    {
        global $wpdb;
        self::maybe_install();

        $now = $this->now();
        $row = array(
            'transaction_id'         => (string) $data['transaction_id'],
            'order_id'               => (int) $data['order_id'],
            'payment_type'           => isset($data['payment_type']) ? (string) $data['payment_type'] : LX_Payment_Status_Manager::TYPE_ONLINE,
            'gateway'                => strtolower(trim((string) $data['gateway'])),
            'gateway_transaction_id' => isset($data['gateway_transaction_id']) && $data['gateway_transaction_id'] !== '' ? (string) $data['gateway_transaction_id'] : null,
            'payment_status'         => (string) $data['payment_status'],
            'amount'                 => (float) $data['amount'],
            'refunded_amount'        => isset($data['refunded_amount']) ? (float) $data['refunded_amount'] : 0.0,
            'currency'               => strtoupper(trim((string) ($data['currency'] ?? 'VND'))),
            'created_at'             => !empty($data['created_at']) ? (string) $data['created_at'] : $now,
            'updated_at'             => !empty($data['updated_at']) ? (string) $data['updated_at'] : $now,
            'paid_at'                => !empty($data['paid_at']) ? (string) $data['paid_at'] : null,
            'expired_at'             => !empty($data['expired_at']) ? (string) $data['expired_at'] : null,
            'gateway_response'       => isset($data['gateway_response']) ? wp_json_encode($data['gateway_response']) : null,
            'failure_reason'         => isset($data['failure_reason']) && $data['failure_reason'] !== '' ? (string) $data['failure_reason'] : null,
            'meta_json'              => isset($data['meta']) ? wp_json_encode($data['meta']) : null,
        );

        $wpdb->insert(
            self::tx_table(),
            $row,
            array('%s', '%d', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
        );

        $row['id'] = (int) $wpdb->insert_id;
        return $this->hydrate_tx($row);
    }

    /**
     * {@inheritdoc}
     */
    public function find_by_id($transaction_id)
    {
        global $wpdb;
        self::maybe_install();

        $sql = $wpdb->prepare(
            'SELECT * FROM ' . self::tx_table() . ' WHERE transaction_id = %s LIMIT 1',
            (string) $transaction_id
        );
        $row = $wpdb->get_row($sql, ARRAY_A);
        return $this->hydrate_tx($row);
    }

    /**
     * {@inheritdoc}
     */
    public function find_by_gateway_transaction_id($gateway, $gateway_transaction_id)
    {
        global $wpdb;
        self::maybe_install();

        $gw_tx = trim((string) $gateway_transaction_id);
        if ($gw_tx === '') {
            return null;
        }

        $sql = $wpdb->prepare(
            'SELECT * FROM ' . self::tx_table() . ' WHERE gateway = %s AND gateway_transaction_id = %s ORDER BY id DESC LIMIT 1',
            strtolower(trim((string) $gateway)),
            $gw_tx
        );
        $row = $wpdb->get_row($sql, ARRAY_A);
        return $this->hydrate_tx($row);
    }

    /**
     * {@inheritdoc}
     */
    public function find_by_order_id($order_id, $order = 'DESC')
    {
        global $wpdb;
        self::maybe_install();

        $direction = strtoupper((string) $order) === 'ASC' ? 'ASC' : 'DESC';
        $sql       = $wpdb->prepare(
            'SELECT * FROM ' . self::tx_table() . ' WHERE order_id = %d ORDER BY id ' . $direction,
            (int) $order_id
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return array();
        }

        $items = array();
        foreach ($rows as $row) {
            $hydrated = $this->hydrate_tx($row);
            if ($hydrated !== null) {
                $items[] = $hydrated;
            }
        }
        return $items;
    }

    /**
     * {@inheritdoc}
     */
    public function update($transaction_id, array $fields)
    {
        global $wpdb;
        self::maybe_install();

        $allowed = array(
            'gateway_transaction_id' => '%s',
            'payment_status'         => '%s',
            'refunded_amount'        => '%f',
            'updated_at'             => '%s',
            'paid_at'                => '%s',
            'expired_at'             => '%s',
            'gateway_response'       => '%s',
            'failure_reason'         => '%s',
            'meta_json'              => '%s',
        );

        $data    = array();
        $formats = array();

        if (!isset($fields['updated_at'])) {
            $fields['updated_at'] = $this->now();
        }

        if (isset($fields['meta']) && is_array($fields['meta'])) {
            $fields['meta_json'] = wp_json_encode($fields['meta']);
            unset($fields['meta']);
        }

        if (isset($fields['gateway_response']) && is_array($fields['gateway_response'])) {
            $fields['gateway_response'] = wp_json_encode($fields['gateway_response']);
        }

        foreach ($fields as $key => $val) {
            if (!isset($allowed[$key])) {
                continue;
            }
            $data[$key] = $val;
            $formats[]  = $allowed[$key];
        }

        if (empty($data)) {
            return $this->find_by_id($transaction_id);
        }

        $wpdb->update(
            self::tx_table(),
            $data,
            array('transaction_id' => (string) $transaction_id),
            $formats,
            array('%s')
        );

        return $this->find_by_id($transaction_id);
    }

    /**
     * {@inheritdoc}
     */
    public function has_event($gateway, $event_id)
    {
        global $wpdb;
        self::maybe_install();

        $event_key = self::make_event_key($gateway, $event_id);
        $sql       = $wpdb->prepare(
            'SELECT id FROM ' . self::events_table() . ' WHERE event_key = %s LIMIT 1',
            $event_key
        );
        return (bool) $wpdb->get_var($sql);
    }

    /**
     * {@inheritdoc}
     */
    public function record_event(array $event)
    {
        global $wpdb;
        self::maybe_install();

        $gateway   = strtolower(trim((string) ($event['gateway'] ?? '')));
        $event_id  = trim((string) ($event['event_id'] ?? ''));
        $event_key = self::make_event_key($gateway, $event_id);

        if ($gateway === '' || $event_id === '') {
            return false;
        }

        $table = self::events_table();
        $sql   = $wpdb->prepare(
            "INSERT IGNORE INTO {$table}
                (event_key, gateway, event_id, transaction_id, order_id, event_type, from_status, to_status, amount, currency, signature_valid, source, payload_json, created_at)
             VALUES (%s, %s, %s, %s, %d, %s, %s, %s, %s, %s, %d, %s, %s, %s)",
            $event_key,
            $gateway,
            $event_id,
            (string) ($event['transaction_id'] ?? ''),
            (int) ($event['order_id'] ?? 0),
            (string) ($event['event_type'] ?? LX_Payment_Status_Manager::EVENT_PAYMENT),
            isset($event['from_status']) && $event['from_status'] !== '' ? (string) $event['from_status'] : null,
            (string) ($event['to_status'] ?? ''),
            isset($event['amount']) && $event['amount'] !== null ? number_format((float) $event['amount'], 4, '.', '') : null,
            isset($event['currency']) && $event['currency'] !== '' ? strtoupper((string) $event['currency']) : null,
            !empty($event['signature_valid']) ? 1 : 0,
            (string) ($event['source'] ?? LX_Payment_Status_Manager::SOURCE_WEBHOOK),
            isset($event['payload']) ? wp_json_encode($event['payload']) : null,
            !empty($event['created_at']) ? (string) $event['created_at'] : $this->now()
        );

        $affected = $wpdb->query($sql);
        return $affected === 1;
    }

    /**
     * {@inheritdoc}
     */
    public function get_events_by_order($order_id)
    {
        global $wpdb;
        self::maybe_install();

        $sql  = $wpdb->prepare(
            'SELECT * FROM ' . self::events_table() . ' WHERE order_id = %d ORDER BY id DESC',
            (int) $order_id
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return array();
        }
        return array_map(array($this, 'hydrate_event'), $rows);
    }

    /**
     * {@inheritdoc}
     */
    public function get_events_by_transaction($transaction_id)
    {
        global $wpdb;
        self::maybe_install();

        $sql  = $wpdb->prepare(
            'SELECT * FROM ' . self::events_table() . ' WHERE transaction_id = %s ORDER BY id DESC',
            (string) $transaction_id
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return array();
        }
        return array_map(array($this, 'hydrate_event'), $rows);
    }

    /**
     * {@inheritdoc}
     */
    public function query_transactions(array $args = array())
    {
        global $wpdb;
        self::maybe_install();

        $where  = array('1=1');
        $params = array();

        if (!empty($args['order_id'])) {
            $where[]  = 'order_id = %d';
            $params[] = (int) $args['order_id'];
        }
        if (!empty($args['gateway'])) {
            $where[]  = 'gateway = %s';
            $params[] = strtolower(trim((string) $args['gateway']));
        }
        if (!empty($args['payment_type'])) {
            $where[]  = 'payment_type = %s';
            $params[] = strtolower(trim((string) $args['payment_type']));
        }
        if (!empty($args['payment_status'])) {
            $where[]  = 'payment_status = %s';
            $params[] = strtolower(trim((string) $args['payment_status']));
        }
        if (!empty($args['search'])) {
            $like     = '%' . $wpdb->esc_like((string) $args['search']) . '%';
            $where[]  = '(transaction_id LIKE %s OR gateway_transaction_id LIKE %s)';
            $params[] = $like;
            $params[] = $like;
        }

        $limit  = isset($args['limit']) ? max(1, min(200, (int) $args['limit'])) : 50;
        $offset = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;

        $where_sql = implode(' AND ', $where);
        $table     = self::tx_table();

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
        if (!empty($params)) {
            $count_sql = $wpdb->prepare($count_sql, $params);
        }
        $total = (int) $wpdb->get_var($count_sql);

        $list_sql    = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
        $list_params = array_merge($params, array($limit, $offset));
        $rows        = $wpdb->get_results($wpdb->prepare($list_sql, $list_params), ARRAY_A);

        $items = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $hydrated = $this->hydrate_tx($row);
                if ($hydrated !== null) {
                    $items[] = $hydrated;
                }
            }
        }

        return array(
            'items' => $items,
            'total' => $total,
        );
    }
}
