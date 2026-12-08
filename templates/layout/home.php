<?php
$isUserPortal = $this->request->getSession()->read('user_id') > 0
	&& in_array($this->request->getSession()->read('user_type'), ['School', 'Student', 'Teacher_Parent', 'Judge'], true);
$entrancePage = !$isUserPortal ? $this->fetch('publicEntrance') : '';
?>
<!doctype html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#1c2452">
	<?php if ($isUserPortal) { ?>
	<script>
		try {
			document.documentElement.dataset.portalTheme = localStorage.getItem("acpPortalTheme") === "dark" ? "dark" : "light";
		} catch (error) {
			console.warn("Night mode preferences are unavailable.", error);
		}
	</script>
	<?php } ?>
	<link rel="manifest" href="<?php echo HTTP_PATH; ?>/manifest.json">
	<link rel="apple-touch-icon" href="<?php echo HTTP_PATH; ?>/img/pwa-icon-192.png">
	<link rel="shortcut icon" type="image/x-icon" href="<?php echo HTTP_PATH; ?>/img/favicon.ico" />
	<title>
		<?php echo isset($title_for_layout) ? $title_for_layout : SITE_TITLE; ?>
	</title>
	<?php //echo $this->Html->css('front/font-awesome.min.css'); ?>
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
		integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw=="
		crossorigin="anonymous" referrerpolicy="no-referrer" />
	<?php echo $this->Html->css('front/bootstrap.min.css'); ?>
	<?php echo $this->Html->css('front/style_front.css?v=20261111d'); ?>
	<?php echo $this->Html->css('front/responsive.css?v=20260826e'); ?>
	<?php echo $this->Html->css('front/forms.css?v=20260918c'); ?>
	<?php echo $this->Html->css('front/font-awesome.min.css'); ?>
	<?php if ($isUserPortal) { echo $this->Html->css('front/portal.css?v=20261113k'); } ?>
	<?php if ($entrancePage) { echo $this->Html->css('front/public-entrance.css?v=8'); } ?>
	<?php echo $this->Html->script('front/jquery.min.js'); ?>
	<?php echo $this->Html->script('front/validate.js'); ?>
</head>

<body class="<?= $isUserPortal ? 'user-portal' : ($entrancePage ? 'public-site entrance-site' : 'public-site') ?>">
	<!-- Header Start -->
	<?php echo $this->element($isUserPortal ? 'portal_header' : ($entrancePage ? 'Homes/public_entrance_header' : 'header'), ['entrancePage' => $entrancePage]); ?>
    <?= $this->element('school_student_access_banner') ?>
	<!-- Header End -->

	<!-- Middle content Start -->
	<?php if ($isUserPortal) { ?><div id="portal-content" tabindex="-1"><?php } else { ?><main class="public-content"><?php } ?>
	<?php echo $this->fetch('content'); ?>
	<?php if ($isUserPortal) { ?></div><?php } else { ?></main><?php } ?>
	<!-- Middle content End -->

	<!-- Footer Start -->
	<?php echo $this->element($isUserPortal ? 'portal_footer' : ($entrancePage ? 'Homes/public_entrance_footer' : 'footer')); ?>
	<!-- Footer End -->

	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"
		integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4"
		crossorigin="anonymous"></script>

	<script type="text/javascript">
		window.onload = function () {
			setTimeout("hideSessionMessage()", 8000);
		};
		function hideSessionMessage() {
			$('.ersu_message').fadeOut("slow");
		}
	</script>
	<script>
		$(document).ready(function () {
			if ($("body").hasClass("user-portal")) {
				return;
			}
			var sidebarStateKey = "acpUserSidebarHidden";
			var mobileSidebarMaxWidth = 767;

			function isMobileSidebarView() {
				return window.matchMedia("(max-width: " + mobileSidebarMaxWidth + "px)").matches;
			}

			function setSidebarState($row, $sidebar, hidden) {
				if (!$row.length) {
					return;
				}
				$row.toggleClass("user-sidebar-hidden", hidden);

				if ($sidebar && $sidebar.length) {
					if (hidden) {
						$sidebar.removeClass("show");
					} else if (isMobileSidebarView()) {
						$sidebar.addClass("show");
					} else {
						$sidebar.removeClass("show");
					}
				}

				$(".user-header-sidebar-toggle, .user-sidebar-toggle").attr("aria-expanded", !hidden);
			}

			function readSidebarState() {
				try {
					return localStorage.getItem(sidebarStateKey) === "1";
				} catch (e) {
					return false;
				}
			}

			function writeSidebarState(hidden) {
				try {
					localStorage.setItem(sidebarStateKey, hidden ? "1" : "0");
				} catch (e) {
					// Ignore storage failures (private mode, blocked storage, etc.)
				}
			}

			function getSidebarRow() {
				var $sidebar = $(".sidebar").first();
				return $sidebar.length ? $sidebar.closest(".row") : $();
			}

			function getSidebar() {
				return $(".sidebar").first();
			}

			function toggleSidebar($row) {
				if (!$row.length) {
					return;
				}
				var $sidebar = getSidebar();
				var willHide = !$row.hasClass("user-sidebar-hidden");
				setSidebarState($row, $sidebar, willHide);
				writeSidebarState(willHide);
			}

			var $initialRow = getSidebarRow();
			if ($initialRow.length) {
				setSidebarState($initialRow, getSidebar(), readSidebarState());
			}

			$(".user-header-sidebar-toggle").on("click", function () {
				toggleSidebar(getSidebarRow());
			});
			$(".user-sidebar-toggle").on("click keydown", function (event) {
				if (event.type === "keydown" && event.key !== "Enter" && event.key !== " ") {
					return;
				}
				event.preventDefault();
				var $row = $(this).closest(".row");
				toggleSidebar($row);
			});
		});
	</script>

	<link href="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.6-rc.0/css/select2.min.css" rel="stylesheet" />
	<script src="https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.6-rc.0/js/select2.min.js"></script>

	<style type="text/css">
		.select2 .selection {
			display: block;
			color: #248cc9 !important;
		}

		.select2-container {
			display: block !important;
			width: auto !important;
			margin-bottom: -24px;
		}

		.select2-container--default .select2-selection--single {
			display: block;
			border-radius: 10px;
			color: #248cc9 !important;
			border: solid 2px #000 !important;
			padding: 6px;
			height: 40px !important;
		}

		.select2-container--default .select2-selection--single .select2-selection__arrow {
			height: 26px;
			position: absolute;
			top: 6px;
			right: 6px;
			width: 20px;
		}

		.select2-container--default .select2-selection--multiple {
			background-color: white;
			border: 2px solid #000;
			border-radius: 10px;
			cursor: text;
		}
		
		#goTop {
		  position: fixed;
		  bottom: 40px;
		  right: 40px;
		  display: none;
		  background-color: #333;
		  color: white;
		  padding: 10px 15px;
		  border-radius: 5px;
		  text-decoration: none;
		  font-size: 16px;
		  z-index: 999;
		  transition: opacity 0.3s;
		}

		#goTop:hover {
		  background-color: #555;
		}
	</style>

<script>
  $(document).ready(function() {
    // Show/hide button on scroll
    $(window).scroll(function() {
      if ($(this).scrollTop() > 200) {
        $('#goTop').fadeIn();
      } else {
        $('#goTop').fadeOut();
      }
    });

    // Scroll to top on click
    $('#goTop').click(function(e) {
      e.preventDefault();
      $('html, body').animate({scrollTop: 0}, 600);
    });
  });
</script>
<a href="#" id="goTop" title="Go to top">↑ Top</a>

<!-- PWA: offline status bar -->
<div id="acp-offline-bar" style="display:none;position:fixed;bottom:0;left:0;right:0;z-index:9999;background:#1c2452;color:#fff;padding:10px 18px;font-size:14px;font-weight:600;align-items:center;justify-content:space-between;gap:12px;">
  <span>📡 You are offline — evaluations will sync when you reconnect.</span>
  <span id="acp-sync-badge" style="display:none;background:#d6b23c;color:#1c2452;border-radius:999px;padding:3px 12px;font-size:12px;font-weight:700;"></span>
</div>

<!-- PWA: install button (shown by JS when available) -->
<button id="acp-install-btn" style="display:none;position:fixed;bottom:56px;right:18px;z-index:9999;background:#1c2452;color:#fff;border:none;border-radius:10px;padding:10px 18px;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,0.22);">📲 Install App</button>

<script src="<?php echo HTTP_PATH; ?>/js/acp-pwa.js"></script>
<?php echo $this->Html->script('front/particle-repulsion.js?v=20261112a'); ?>
<?php echo $this->Html->script('front/elastic-typography.js?v=20261029f'); ?>
<?php if ($isUserPortal) { echo $this->Html->script('front/portal.js?v=20261202a'); } ?>
</body>

</html>