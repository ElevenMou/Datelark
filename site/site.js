/**
 * The landing page's two videos. Without this script the page shows a still
 * calendar, and the "Watch" link opens the video file.
 */
( () => {
	const sheet = document.querySelector( '.hero .sheet' );
	const loop = sheet.querySelector( 'video' );
	const pause = sheet.querySelector( '.pause' );
	const film = document.getElementById( 'film' );
	const movie = film.querySelector( 'video' );
	let stopped = false;

	const playLoop = () => {
		if ( ! stopped && ! film.open ) {
			loop.play().catch( () => {} );
		}
	};

	// The calendar in the first screen: silent, and still for people who ask for less motion.
	if ( ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		const phone = window.matchMedia( '(max-width: 599px)' );
		const load = () => {
			loop.src = `assets/video/${ phone.matches ? 'hero-phone' : 'hero' }.mp4`;
			playLoop();
		};
		loop.addEventListener( 'playing', () => {
			loop.hidden = false;
			pause.hidden = false;
		} );
		pause.addEventListener( 'click', () => {
			stopped = ! stopped;
			pause.textContent = stopped ? 'Play' : 'Pause';
			if ( stopped ) {
				loop.pause();
			} else {
				playLoop();
			}
		} );
		phone.addEventListener( 'change', load );
		load();
	}

	// The full video, with sound, over the page.
	document.querySelector( '.watch' ).addEventListener( 'click', ( event ) => {
		event.preventDefault();
		loop.pause();
		film.showModal();
		movie.play().catch( () => {} );
	} );
	film.addEventListener( 'click', ( event ) => {
		if ( event.target === film ) {
			film.close();
		}
	} );
	film.addEventListener( 'close', () => {
		movie.pause();
		if ( loop.src ) {
			playLoop();
		}
	} );
} )();
