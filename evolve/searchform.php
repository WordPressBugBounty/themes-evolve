<?php

/*
   Displays Search Form
   ======================================= */

?>

<form action="<?php echo esc_url(home_url()); ?>" method="get" class="search-form">
    <label>
        <input type="text" name="s" class="form-control" aria-label="<?php esc_attr_e( 'Type your search', 'evolve' ); ?>"
               placeholder="<?php _e( 'Type your search', 'evolve' ); ?>"/>

		<?php echo evolve_get_svg( 'search' ); ?>

        <button class="search-button" type="submit" aria-label="<?php echo esc_attr_x( 'Search', 'submit button' ); ?>"></button>
    </label>
</form>

