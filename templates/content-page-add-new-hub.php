<main>
  <div class="container">
    <div class="mx-auto max-w-3xl w-full">
      <?php while (have_posts()) : the_post(); ?>
        <h1><?php echo \Tofino\Helpers\title(); ?></h1>
        <div class="rich-text"><?php the_content(); ?></div>
      <?php endwhile; ?>
    </div>
  </div>
</main>
