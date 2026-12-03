<?php
namespace CF7_Submissions\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Generic Database class for handling database operations across different tables.
 */
class Database {

	/**
	 * The WordPress database access abstraction object.
	 *
	 * @var \wpdb
	 */
	protected $db;

	/**
	 * The common prefix for the tables.
	 *
	 * @var string
	 */
	protected $prefix = 'cf7_';

	/**
	 * The full database table name including the prefix.
	 *
	 * @var string
	 */
	protected $table_name;

	/**
	 * The primary key for the specific table.
	 *
	 * @var string
	 */
	protected $primary_key;

	/**
	 * Allowed SQL operators for WHERE conditions.
	 *
	 * @var array
	 */
	protected $allowed_operators = array( '=', '!=', '<>', '>', '<', '>=', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN' );

	/**
	 * Constructor to set up database operations.
	 *
	 * @param string $table_name Table name for the specific entity (without prefix).
	 * @param string $primary_key The primary key for the specific table.
	 */
	public function __construct( $table_name = null, $primary_key = 'id' ) {
		global $wpdb;

		$this->db          = $wpdb;
		$this->table_name  = $this->db->prefix . $this->prefix . $table_name;
		$this->primary_key = $primary_key;
	}

	/**
	 * Gets the table name
	 *
	 * @return string $table_name Table name for the specific entity (with prefix).
	 */
	public function get_table() {
		return $this->table_name;
	}

	/**
	 * Creates a new table in the database based on the table name provided during the object's instantiation.
	 *
	 * @param array $columns Associative array of column definitions.
	 * @param array $options Additional options for table creation like primary key.
	 * @return bool True when the table exists after the call.
	 */
	public function create_table( $columns, $options = array() ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $this->db->get_charset_collate();
		$sql             = "CREATE TABLE {$this->table_name} (\n";

		// Add columns.
		foreach ( $columns as $column => $definition ) {
			$sql .= "$column $definition,\n";
		}

		// Add primary key.
		if ( ! empty( $options['primary_key'] ) ) {
			$sql .= "PRIMARY KEY  ({$options['primary_key']}),\n";
		} else {
			$sql .= "PRIMARY KEY  ({$this->primary_key}),\n";
		}

		// Add unique keys.
		if ( ! empty( $options['unique_keys'] ) ) {
			foreach ( $options['unique_keys'] as $key => $columns ) {
				$sql .= "UNIQUE KEY $key ($columns),\n";
			}
		}

		// Add indexes.
		if ( ! empty( $options['indexes'] ) ) {
			foreach ( $options['indexes'] as $index => $columns ) {
				$sql .= "KEY $index ($columns),\n";
			}
		}

		// Remove trailing comma.
		$sql = rtrim( $sql, ",\n" ) . "\n) $charset_collate;";

		// Execute dbDelta.
		dbDelta( $sql );

		// Check if the table exists after creation.
		$like = $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $this->table_name ) );

		return $this->table_name === $this->db->get_var( $like );
	}


	/**
	 * Drops the table from the database.
	 *
	 * @return void
	 */
	public function drop_table() {
		$sql = "DROP TABLE IF EXISTS {$this->table_name}";
		$this->db->query( $sql );
	}

	/**
	 * Retrieves an entry by its primary key ID.
	 *
	 * @param int $id The ID of the entry to retrieve.
	 * @return object|null The object if found, otherwise null.
	 */
	public function get_by_id( $id ) {
		$query = $this->db->prepare( "SELECT * FROM {$this->table_name} WHERE {$this->primary_key} = %d", $id );

		return $this->db->get_row( $query );
	}

	/**
	 * Inserts a new entry into the database.
	 *
	 * @param array $data Associative array of data to insert.
	 * @return int|null The last inserted ID or null on failure.
	 */
	public function insert_row( $data ) {
		if ( $this->db->insert( $this->table_name, $data ) ) {
			return $this->db->insert_id;
		}

		return null;
	}

	/**
	 * Updates an existing entry.
	 *
	 * @param int   $id The ID of the entry to update.
	 * @param array $data Associative array of data to update.
	 * @return bool True if the query ran, false on error.
	 */
	public function update_row( $id, array $data ) {
		/*
		 * $wpdb->update() returns 0 when the row matched but nothing changed,
		 * which is a success, not a failure — only `false` signals an error.
		 */
		return false !== $this->db->update( $this->table_name, $data, array( $this->primary_key => $id ) );
	}

	/**
	 * Deletes an entry by its primary key ID.
	 *
	 * @param int $id The ID of the entry to delete.
	 * @return bool True if the query ran, false on error.
	 */
	public function delete_row( $id ) {
		return false !== $this->db->delete( $this->table_name, array( $this->primary_key => $id ) );
	}

	/**
	 * Deletes every row matching all the given column values.
	 *
	 * Refuses an empty condition set so a bad caller cannot truncate the table.
	 *
	 * @param array $where Column => value pairs, combined with AND.
	 * @return bool True if the query ran, false on error or empty conditions.
	 */
	public function delete_where( array $where ) {
		if ( empty( $where ) ) {
			return false;
		}

		return false !== $this->db->delete( $this->table_name, $where );
	}

	/**
	 * Retrieves the distinct values of one column.
	 *
	 * @param string $column Column name.
	 * @return array Distinct values, empty when the column name is invalid.
	 */
	public function get_distinct( $column ) {
		$column = $this->esc_identifier( $column );

		if ( null === $column ) {
			return array();
		}

		return $this->db->get_col( "SELECT DISTINCT {$column} FROM {$this->table_name}" );
	}

	/**
	 * Validates and backtick-quotes a column identifier for safe interpolation.
	 *
	 * Column/table identifiers cannot be passed through $wpdb->prepare(), so they
	 * must be whitelisted. Only plain identifiers (letters, digits, underscore)
	 * are allowed; anything else returns null and should be skipped by the caller.
	 *
	 * @param string $identifier The column identifier.
	 * @return string|null Backtick-quoted identifier, or null if invalid.
	 */
	protected function esc_identifier( $identifier ) {
		if ( ! is_string( $identifier ) || ! preg_match( '/^[a-zA-Z0-9_]+$/', $identifier ) ) {
			return null;
		}

		return "`{$identifier}`";
	}

	/**
	 * Retrieves multiple entries based on associative array of conditions.
	 *
	 * This method dynamically builds a query to retrieve rows from the database
	 * table, allowing for flexible conditions, sorting, pagination, and nested conditions.
	 *
	 * CONDITIONS EXAMPLES:
	 * - Basic conditions: `[ [ 'status' => 'active' ], [ 'price' => 100 ] ]`
	 *   Produces: `WHERE status = 'active' AND price = 100`
	 * - Nested conditions: `[ [ 'price' => [ '>', 50 ] ] ]`
	 *   Produces: `WHERE price > 50`
	 * - Multiple nested conditions: `[ [ 'price' => [ '>', 50 ] ], [ 'quantity' => [ '<', 20 ] ] ]`
	 *   Produces: `WHERE price > 50 AND quantity < 20`
	 *
	 * SORTING EXAMPLES:
	 * - Default sorting by ID ascending: `'ASC'`
	 * - For descending order: `'DESC'`
	 *
	 * PAGINATION EXAMPLES:
	 * - Limit to 10 rows: `$limit = 10`
	 * - Skip the first 5 rows: `$offset = 5`
	 *
	 * @param array  $conditions Associative array of conditions.
	 *    - For simple conditions: `[ [ 'column' => 'value' ] ]` (e.g., `[ [ 'status' => 'active' ] ]`).
	 *    - For nested conditions: `[ [ 'column' => [ 'operator', value ] ] ]` (e.g., `[ [ 'price' => [ '>', 50 ] ] ]`).
	 *
	 * @param int    $limit The number of rows to return. Defaults to 0 (no limit).
	 * @param int    $offset The number of rows to skip before starting to return results. Defaults to 0.
	 * @param string $order The sorting order ('ASC' or 'DESC'). Defaults to 'ASC'.
	 * @param string $order_by Column to sort by. Defaults to the primary key.
	 *
	 * @return array Array of objects if found, otherwise an empty array.
	 *
	 * USAGE EXAMPLES:
	 *
	 * Example 1: Retrieve all active rows with price > 100, sorted descending
	 * $rows = $db->get_rows(
	 *     [
	 *          [ 'status'  => 'active' ],
	 *          [ 'price'   => [ '>', 100 ]
	 *     ],
	 *     10, // Limit
	 *     0,  // Offset
	 *     'DESC' // Order
	 * );
	 *
	 * Example 2: Retrieve rows with multiple conditions and pagination
	 * $rows = $db->get_rows(
	 *     [
	 *         [ 'price'    => [ '>', 50 ] ],
	 *         [ 'quantity' => [ '<', 20 ] ],
	 *     ],
	 *     5,  // Limit
	 *     10, // Offset
	 *     'ASC' // Order
	 * );
	 *
	 * Example 3: Retrieve rows without any conditions (get all)
	 * $rows = $db->get_rows( [], 20, 0, 'ASC');
	 */
	public function get_rows( $conditions = array(), $limit = 0, $offset = 0, $order = 'DESC', $order_by = null ) {
		$parsed           = $this->build_where_clause( $conditions );
		$where_clause_str = $parsed['clause'];
		$values           = $parsed['values'];

		$order_by_col = sanitize_key( $order_by ?? $this->primary_key );
		$order_dir    = strtoupper( $order ) === 'DESC' ? 'DESC' : 'ASC';
		$order_clause = " ORDER BY {$order_by_col} {$order_dir}";

		$query = "SELECT * FROM {$this->table_name} $where_clause_str $order_clause";

		if ( $limit > 0 ) {
			$query   .= ' LIMIT %d';
			$values[] = $limit;

			if ( $offset > 0 ) {
				$query   .= ' OFFSET %d';
				$values[] = $offset;
			}
		}

		$prepared_query = ! empty( $values ) ? $this->db->prepare( $query, ...$values ) : $query;

		return $this->db->get_results( $prepared_query );
	}

	/**
	 * Retrieves the total count of entries based on conditions.
	 *
	 * Uses the same condition format as get_rows():
	 * - Basic: `[ [ 'status' => 'active' ] ]`
	 * - Operators: `[ [ 'price' => [ '>', 50 ] ] ]`
	 * - IN: `[ [ 'status' => [ 'IN', [ 'active', 'pending' ] ] ] ]`
	 *
	 * @param array $conditions Array of condition arrays (same format as get_rows).
	 * @return int The count of entries.
	 */
	public function get_count( $conditions = array() ) {
		$parsed           = $this->build_where_clause( $conditions );
		$where_clause_str = $parsed['clause'];
		$values           = $parsed['values'];

		$query = "SELECT COUNT(*) FROM {$this->table_name} $where_clause_str";

		$prepared_query = ! empty( $values ) ? $this->db->prepare( $query, ...$values ) : $query;

		return (int) $this->db->get_var( $prepared_query );
	}

	/**
	 * Picks the $wpdb->prepare() placeholder that matches a value's type.
	 *
	 * `is_numeric()` alone is not enough: it is true for floats and for numeric
	 * strings, and `%d` would silently truncate `10.5` to `10`. LIKE comparisons
	 * always bind as strings so wildcards survive.
	 *
	 * @param mixed  $value    The value being bound.
	 * @param string $operator Optional. The comparison operator in use.
	 * @return string One of `%d`, `%f` or `%s`.
	 */
	protected function placeholder_for( $value, $operator = '=' ) {
		if ( in_array( strtoupper( $operator ), array( 'LIKE', 'NOT LIKE' ), true ) ) {
			return '%s';
		}

		if ( is_bool( $value ) || is_int( $value ) ) {
			return '%d';
		}

		if ( is_float( $value ) ) {
			return '%f';
		}

		if ( is_string( $value ) && is_numeric( $value ) ) {
			// Preserve leading zeros and other formatting by binding as a string.
			return ctype_digit( ltrim( $value, '-' ) ) && '0' !== substr( ltrim( $value, '-' ), 0, 1 ) ? '%d' : '%s';
		}

		return '%s';
	}

	/**
	 * Builds a WHERE clause from a conditions array.
	 *
	 * @param array $conditions Array of condition arrays.
	 * @return array { 'clause' => string, 'values' => array }
	 */
	protected function build_where_clause( $conditions = array() ) {
		$where_clause = array();
		$values       = array();

		if ( ! empty( $conditions ) && is_array( $conditions ) ) {

			// Ensure 2-level conditions.
			if ( ! is_array( reset( $conditions ) ) ) {
				$conditions = array( $conditions );
			}

			foreach ( $conditions as $condition ) {
				if ( is_array( $condition ) ) {
					foreach ( $condition as $column => $value ) {

						// Whitelist and quote the column identifier (cannot be prepared).
						$column = $this->esc_identifier( $column );
						if ( null === $column ) {
							continue;
						}

						// Handle IN/NOT IN operator: `[ 'key' => [ 'IN', [ value1, value2 ] ] ]`.
						if ( is_array( $value ) && 2 === count( $value ) && is_array( $value[1] ) ) {
							$op = strtoupper( $value[0] );
							if ( ! in_array( $op, array( 'IN', 'NOT IN' ), true ) ) {
								continue;
							}
							$_values = $value[1];
							if ( empty( $_values ) ) {
								continue;
							}
							$placeholders   = implode( ', ', array_map( array( $this, 'placeholder_for' ), $_values ) );
							$where_clause[] = "{$column} {$op} ({$placeholders})";
							$values         = array_merge( $values, array_values( $_values ) );
						} elseif ( is_array( $value ) && 2 === count( $value ) && ! is_array( $value[1] ) ) {
							// Handle comparison operators: `[ 'key' => [ '>=', 'value' ] ]`.
							$operator = strtoupper( $value[0] );
							if ( ! in_array( $operator, $this->allowed_operators, true ) ) {
								continue;
							}
							$_value         = $value[1];
							$where_clause[] = "{$column} {$operator} " . $this->placeholder_for( $_value, $operator );
							$values[]       = $_value;
						} else {
							// Handle single conditions like `[ 'key' => 'value' ]`.
							$where_clause[] = "{$column} = " . $this->placeholder_for( $value );
							$values[]       = $value;
						}
					}
				}
			}
		}

		$clause = ! empty( $where_clause ) ? 'WHERE ' . implode( ' AND ', $where_clause ) : '';

		return array(
			'clause' => $clause,
			'values' => $values,
		);
	}

	/**
	 * Executes a prepared SQL query.
	 *
	 * @param string $sql    The SQL query with placeholders.
	 * @param mixed  ...$args Values to substitute into placeholders.
	 * @return array|object|null Query results.
	 */
	public function exec( $sql, ...$args ) {
		if ( ! empty( $args ) ) {
			$sql = $this->db->prepare( $sql, ...$args );
		}

		return $this->db->get_results( $sql );
	}

	/**
	 * Gets the $db instance
	 */
	public function get_instance() {
		return $this->db;
	}
}
