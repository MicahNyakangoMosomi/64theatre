<?php
declare(strict_types=1);
require_once __DIR__ . '/admin/config/database.php';

$productionsData = [];
try {
    $prodRows = $pdo->query(
        "SELECT title, category, mark, description, note, video_url, thumbnail_path
         FROM productions
         WHERE status = 'active'
         ORDER BY sort_order ASC, id DESC"
    )->fetchAll();
    foreach ($prodRows as $row) {
        $title = (string) $row['title'];
        $mark = trim((string) ($row['mark'] ?? ''));
        if ($mark === '') {
            $words = preg_split('/\s+/', trim($title)) ?: [];
            $mark = count($words) >= 2
                ? strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1))
                : strtoupper(mb_substr($title, 0, 1));
        }
        $productionsData[] = [
            'title' => $title,
            'category' => (string) $row['category'],
            'image' => (string) ($row['thumbnail_path'] ?? ''),
            'mark' => $mark,
            'description' => (string) $row['description'],
            'videoUrl' => (string) ($row['video_url'] ?? ''),
            'note' => (string) ($row['note'] ?? ''),
        ];
    }
} catch (Throwable $exception) {
    error_log('Could not load productions for about.php: ' . $exception->getMessage());
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#050505">
  <meta name="description" content="Meet Hark Angel Films, an independent film and creative media initiative based in Eldoret, Kenya.">
  <title>About Us | Hark Angel Films</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800;900&family=Archivo+Black&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style/about.css?v=productions-1">
</head>
<body>
  <header class="about-nav" id="top">
    <a class="brand" href="index.php" aria-label="Hark Angel Films home"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
    <nav id="site-nav" class="nav-links" aria-label="Main navigation">
      <a href="index.php">Home</a>
      <a href="#about" aria-current="page">About Us</a>
      <a href="#services">Our Services</a>
      <a href="#productions">Productions</a>
      <a class="nav-contact" href="#contact">Get in Touch</a>
    </nav>
  </header>

  <main>
    <section class="about-hero" aria-labelledby="hero-title">
      <video class="hero-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
        <source src="user/assets/videos/video-acting.mp4?v=3" type="video/mp4">
      </video>
      <div class="hero-shade"></div>
      <div class="hero-content wrap">
        <p class="hero-intro">We Are</p>
        <h1 id="hero-title">THE CULTURE</h1>
      </div>
    </section>

    <section class="intro-section" id="about">
      <div class="wrap intro-grid">
        <p class="eyebrow dark-eyebrow">Who we are</p>
        <div>
          <h2>We make room for stories that <span>matter.</span></h2>
          <p class="intro-copy">Hark Angel Films is an independent film and creative media initiative based in Kenya. We develop and produce short films and creative content exploring human experiences, relationships, identity, resilience and social issues.</p>
          <p class="intro-copy">We believe meaningful stories can encourage reflection and conversation. Our work brings care and a clear creative vision to every stage, from the first idea through production and post-production.</p>
        </div>
      </div>
      <div class="yellow-rule"><span></span></div>
    </section>

    <section class="vision-section">
      <div class="wrap vision-grid">
        <p class="eyebrow">Our vision</p>
        <blockquote>“To produce bold and professional stories with clear vision.”</blockquote>
        <span class="vision-mark" aria-hidden="true">HA<span>F</span></span>
      </div>
    </section>

    <section class="services-section" id="services">
      <div class="wrap">
        <div class="section-heading">
          <div><p class="eyebrow dark-eyebrow">From first idea to final frame</p><h2>WE HUSTLE<br><span>WITH THE STORY.</span></h2></div>
          <p>Thoughtful creative support at every stage of production.</p>
        </div>
        <div class="service-grid">
          <article class="service-card service-yellow"><span class="service-no">01</span><h3>Film Production</h3><p>Story development, pre-production planning, production coordination and film production.</p><span class="service-symbol" aria-hidden="true">▶</span></article>
          <article class="service-card service-cyan"><span class="service-no">02</span><h3>Sound</h3><p>On-set sound recording and post-production sound for clear, considered storytelling.</p><span class="service-symbol" aria-hidden="true">〰</span></article>
          <article class="service-card service-orange"><span class="service-no">03</span><h3>Script &amp; Continuity</h3><p>Scripting support, script supervision and continuity coordination.</p><span class="service-symbol" aria-hidden="true">✎</span></article>
          <article class="service-card service-purple"><span class="service-no">04</span><h3>Creative Media</h3><p>Promotional videos, interviews, awareness content and event coverage.</p><span class="service-symbol" aria-hidden="true">✳</span></article>
          <article class="service-card service-red"><span class="service-no">05</span><h3>Post-Production</h3><p>Coordination of editing and colour finishing with appropriate collaborators.</p><span class="service-symbol" aria-hidden="true">◩</span></article>
        </div>
      </div>
    </section>

    <section class="productions-section" id="productions">
      <div class="wrap">
        <div class="section-heading productions-heading">
          <div><p class="eyebrow">Selected work</p><h2>STORIES IN<br><span>MOTION.</span></h2></div>
          <p>From psychological drama to short-film storytelling, each project starts with a story worth exploring.</p>
        </div>
        <div class="production-marquee" aria-label="Selected Hark Angel Films productions">
          <div class="production-track" id="productionTrack"></div>
        </div>
        <p class="gallery-hint">Hover or focus a frame to pause the reel and reveal its title.</p>
      </div>
    </section>

    <section class="collaboration-section">
      <div class="wrap collaboration-grid">
        <p class="eyebrow">A current area of interest</p>
        <div><h2>Stories can open<br>important conversations.</h2><p>Hark Angel Films is seeking a partnership with a qualified mental health organization or professional to support responsible development, consultation and outreach around <strong>ALTERS</strong>.</p><p>Possible collaboration may include script consultation, guidance on portraying therapy and psychological distress, a film screening, and an expert-facilitated audience discussion.</p></div>
      </div>
      <div class="boundary wrap"><span>OUR ROLE</span><p>We contribute creative storytelling and production. We do not provide clinical counselling or mental health treatment. Clinical advice, discussion facilitation and referrals should be provided or approved by qualified professionals.</p></div>
    </section>

  <div class="closing-stack">
    <section class="closing-section" id="contact">
      <video class="closing-video" autoplay muted loop playsinline preload="metadata" aria-hidden="true" poster="user/assets/images/logo-2.png"><source src="user/assets/videos/vecteezy_front-view-of-a-silhouette-of-a-person-turning-on-and_1616319.mp4" type="video/mp4"></video>
      <div class="closing-shade"></div>
      <div class="closing-content"><p class="eyebrow">Based in Eldoret, Kenya</p><h2>HAVE A STORY<br>TO TELL?</h2><a class="button button-light" href="mailto:harkangel5735@gmail.com">Let’s create together <span aria-hidden="true">↗</span></a></div>
      <footer class="about-footer">
        <div class="wrap footer-grid">
          <div class="footer-company"><a class="footer-brand" href="index.php"><img src="user/assets/images/logo-2.png" alt="Hark Angel Films"></a><p>Bold stories. Clear vision.</p><p class="footer-address">Eldoret, Kenya<br>P.O. Box 1125–30100</p></div>
          <div><h2>Company</h2><a href="#about">About Us</a><a href="#productions">Selected Productions</a><a href="#services">Creative Services</a></div>
          <div><h2>Get in touch</h2><a href="mailto:harkangel5735@gmail.com">harkangel5735@gmail.com</a><a href="tel:+254794577041">0794 577 041</a><a href="https://maps.google.com/?q=Eldoret%2C+Kenya" target="_blank" rel="noreferrer">Eldoret, Kenya</a></div>
          <div><h2>Explore</h2><a href="index.php">Home</a><a href="#contact">Collaboration enquiries</a></div>
        </div>
        <div class="wrap footer-legal"><span>© 2026 Hark Angel Films. All rights reserved.</span><a href="#top">Back to top ↑</a></div>
      </footer>
    </section>
  </div>
  </main>
  <a class="chat-link" href="https://wa.me/254794577041" aria-label="Chat with Hark Angel Films on WhatsApp" target="_blank" rel="noreferrer"><span aria-hidden="true">◉</span></a>
  <button class="back-top" type="button" aria-label="Back to top">↑</button>
  <script>window.HARK_PRODUCTIONS = <?= json_encode($productionsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
  <script src="script/about.js?v=productions-1"></script>
</body>
</html>
