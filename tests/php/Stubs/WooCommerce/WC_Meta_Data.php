<?php
/**
 * Fake of WooCommerce's WC_Meta_Data.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

/**
 * One meta row: id (null until saved), key, value.
 */
class WC_Meta_Data {

	/**
	 * Row ID.
	 *
	 * @var int|null
	 */
	public $id;

	/**
	 * Meta key.
	 *
	 * @var string
	 */
	public $key;

	/**
	 * Meta value.
	 *
	 * @var mixed
	 */
	public $value;

	/**
	 * @param array{id?: int|null, key?: string, value?: mixed} $meta Row.
	 */
	public function __construct( $meta = array() ) {
		$this->id    = $meta['id'] ?? null;
		$this->key   = $meta['key'] ?? '';
		$this->value = $meta['value'] ?? null;
	}

	/**
	 * @return array{id: int|null, key: string, value: mixed}
	 */
	public function get_data() {
		return array(
			'id'    => $this->id,
			'key'   => $this->key,
			'value' => $this->value,
		);
	}
}
