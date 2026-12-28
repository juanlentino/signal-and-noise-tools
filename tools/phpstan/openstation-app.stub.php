<?php
/**
 * The OpenStation App Framework's classes, for static analysis ONLY.
 *
 * apps/ builds its windows on OpenStation, a separate plugin that publishes no
 * stubs. phpstan.neon lists this file under `scanFiles`: PHPStan reads the
 * declarations and nothing ever runs them. Only the members apps/ uses are
 * here, with the signatures of OpenStation 1.1.22
 * (includes/framework/class-app.php, app/class-state.php, app/class-os.php,
 * app/class-effects.php). A mistyped class name is absent here and still fails.
 *
 * @package Signal_And_Noise_Tools
 */

namespace OpenStation {
	final class App {
		/** @param string $id @return self */
		public static function define( $id ) {}
		/** @param string $title @return self */
		public function title( $title ) {}
		/** @param string $icon @return self */
		public function icon( $icon ) {}
		/** @param int $width @param int $height @return self */
		public function size( $width, $height ) {}
		/** @param int $width @param int $height @return self */
		public function min_size( $width, $height ) {}
		/** @param string $placement @return self */
		public function placement( $placement ) {}
		/** @param string ...$capabilities @return self */
		public function capabilities( ...$capabilities ) {}
		/** @param array<string,mixed> $defaults @return self */
		public function state( array $defaults ) {}
		/** @param callable $mount @return self */
		public function mount( callable $mount ) {}
		/** @param string $name @param callable $handler @return self */
		public function action( $name, callable $handler ) {}
		/** @param callable $view @return self */
		public function view( callable $view ) {}
		/** @param callable $data @return self */
		public function data( callable $data ) {}
		/** @param string $path @return self */
		public function client( $path ) {}
		/** @param string ...$types @return self */
		public function watch( ...$types ) {}
		/** @param string $value @param array<string,mixed> $args @return self */
		public function tab( $value, array $args ) {}
		/** @param string $id @param array<string,mixed> $args @return self */
		public function title_bar_button( $id, array $args ) {}
		/** @param array<string,mixed>|callable $config @return self */
		public function config( $config ) {}
	}
}

namespace OpenStation\App {
	final class State {
		/** @param string $key @param mixed $fallback @return mixed */
		public function get( $key, $fallback = null ) {}
		/** @param string $key @param mixed $value @return self */
		public function set( $key, $value ) {}
		/** @param string $key @return self */
		public function reset( $key ) {}
	}

	final class Effects {
		/** @param string $type @param array<string,mixed> $data @return self */
		public function add( $type, array $data = array() ) {}
	}

	final class Os {
		/** @var Effects */
		public $effects;
		/** @var array<string,scalar> */
		public $params = array();
		/** @var string */
		public $view = 'main';
		/** @param string $capability @param mixed ...$args @return bool */
		public function can( $capability, ...$args ) {}
		/** @param string $key @param mixed $fallback @return mixed */
		public function param( $key, $fallback = null ) {}
		/** @param string $key @param mixed $fallback @param string $scope @return mixed */
		public function stored( $key, $fallback = null, $scope = 'user' ) {}
		/** @param string $key @param mixed $value @param string $scope @return self */
		public function store( $key, $value, $scope = 'user' ) {}
		/** @param string $message @param string $type @return self */
		public function toast( $message, $type = '' ) {}
		/** @param string $url @param string $title @param string $icon @return self */
		public function open_url( $url, $title = '', $icon = '' ) {}
		/** @param int $count @return self */
		public function badge( $count ) {}
		/** @param string $type @param string $action @param int|int[] $ids @return self */
		public function announce( $type, $action, $ids ) {}
		/** @return self */
		public function refresh_menu() {}
	}
}
