<?php
/**
 * Fake of WooCommerce's WC_Data: an ID, props, meta in memory, and a save counter.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * Base of every WooCommerce data object.
 */
abstract class WC_Data {

	/**
	 * Object ID.
	 *
	 * @var int
	 */
	protected $id = 0;

	/**
	 * Props with their defaults (set by subclasses).
	 *
	 * @var array<string, mixed>
	 */
	protected $data = array();

	/**
	 * Meta rows.
	 *
	 * @var list<WC_Meta_Data>
	 */
	protected $meta_data = array();

	/**
	 * Times save() ran (test helper).
	 *
	 * @var int
	 */
	private $save_count = 0;

	/**
	 * @param int|object $read An ID (a fake never reads the database).
	 */
	public function __construct( $read = 0 ) {
		if ( is_numeric( $read ) ) {
			$this->set_id( (int) $read );
		}
	}

	public function get_id() {
		return $this->id;
	}

	/**
	 * @param int $id ID.
	 */
	public function set_id( $id ) {
		$this->id = (int) $id;
	}

	/**
	 * @param string $prop Prop.
	 * @return mixed
	 */
	protected function get_prop( $prop ) {
		return $this->data[ $prop ] ?? null;
	}

	/**
	 * @param string $prop  Prop.
	 * @param mixed  $value Value.
	 */
	protected function set_prop( $prop, $value ) {
		$this->data[ $prop ] = $value;
	}

	/**
	 * @param string $key    Meta key.
	 * @param bool   $single One value ('' when missing), or every row.
	 * @param string $context Unused.
	 * @return mixed
	 */
	public function get_meta( $key = '', $single = true, $context = 'view' ) {
		$rows = array_values( array_filter( $this->meta_data, fn ( WC_Meta_Data $meta ) => $meta->key === $key ) );
		if ( ! $single ) {
			return $rows;
		}

		return isset( $rows[0] ) ? $rows[0]->value : '';
	}

	/**
	 * @return list<WC_Meta_Data>
	 */
	public function get_meta_data() {
		return $this->meta_data;
	}

	/**
	 * @param string $key Meta key.
	 */
	public function meta_exists( $key = '' ) {
		return array() !== $this->get_meta( $key, false );
	}

	/**
	 * @param string $key    Meta key.
	 * @param mixed  $value  Value.
	 * @param bool   $unique Replace the existing rows.
	 */
	public function add_meta_data( $key, $value, $unique = false ) {
		if ( $unique ) {
			$this->delete_meta_data( $key );
		}
		$this->meta_data[] = new WC_Meta_Data(
			array(
				'key'   => $key,
				'value' => $value,
			)
		);
	}

	/**
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @param int    $meta_id Unused.
	 */
	public function update_meta_data( $key, $value, $meta_id = 0 ) {
		foreach ( $this->meta_data as $meta ) {
			if ( $meta->key === $key ) {
				$meta->value = $value;
				return;
			}
		}
		$this->add_meta_data( $key, $value );
	}

	/**
	 * @param string $key Meta key.
	 */
	public function delete_meta_data( $key ) {
		$this->meta_data = array_values( array_filter( $this->meta_data, fn ( WC_Meta_Data $meta ) => $meta->key !== $key ) );
	}

	public function save() {
		++$this->save_count;

		return $this->get_id();
	}

	/**
	 * Test helper: how many times save() ran.
	 */
	public function get_save_count(): int {
		return $this->save_count;
	}
}
