<?php

declare(strict_types=1);

if (! function_exists('Yard\ConfigExpander\Tests\current_user_can')) {
	function current_user_can($capability)
	{
		global $current_user_can_return_value;

		return $current_user_can_return_value;
	}
}

function setCurrentUserCanMock($returnValue)
{
	global $current_user_can_return_value;
	$current_user_can_return_value = $returnValue;
}

if (! function_exists('_wp_image_editor_choose')) {
	function _wp_image_editor_choose($args = [])
	{
		return $GLOBALS['image_editor_class'] ?? false;
	}
}

if (! function_exists('wp_get_image_editor')) {
	function wp_get_image_editor($path, $args = [])
	{
		return $GLOBALS['image_editor'];
	}
}

if (! function_exists('is_wp_error')) {
	function is_wp_error($thing)
	{
		return $thing instanceof WP_Error;
	}
}

if (! function_exists('apply_filters')) {
	function apply_filters($hookName, $value, ...$args)
	{
		return $value;
	}
}

if (! function_exists('wp_delete_file')) {
	function wp_delete_file($file)
	{
		@unlink($file);
	}
}
