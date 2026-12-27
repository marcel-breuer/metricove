<script lang="ts">
	let { class: className = '', viewBox = '0 0 800 900' }: { class?: string; viewBox?: string } = $props();
	const skyId = $props.id();

	/** Points on the middle hill, drawn like readings on a curve. */
	const readings = [[60, 604], [190, 560], [610, 548], [740, 500]] as const;
</script>

<svg class="scene {className}" {viewBox} preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
	<defs>
		<linearGradient id={skyId} x1="0" y1="0" x2="0" y2="1">
			<stop offset="0" stop-color="var(--sky-top)" />
			<stop offset="0.72" stop-color="var(--sky-low)" />
		</linearGradient>
	</defs>
	<rect width="800" height="900" fill="url(#{skyId})" />
	<circle cx="606" cy="300" r="62" fill="var(--orb)" />

	<path d="M0 520C90 470 150 430 250 446S420 520 520 492 690 380 800 400V900H0Z" fill="var(--hill-1)" />
	<path d="M0 622C70 602 120 566 190 560S330 600 420 590 540 560 610 548 700 512 800 482V900H0Z" fill="var(--hill-2)" />
	<path d="M0 622C70 602 120 566 190 560S330 600 420 590 540 560 610 548 700 512 800 482" fill="none" stroke="var(--curve)" stroke-width="3" />
	{#each readings as [x, y] (x)}
		<circle cx={x} cy={y} r="7" fill="var(--curve)" stroke="var(--hill-2)" stroke-width="4" />
	{/each}

	<g>
		<path d="M178 724V604" stroke="var(--trunk)" stroke-width="6" stroke-linecap="round" />
		<ellipse cx="178" cy="580" rx="36" ry="58" fill="var(--tree)" />
		<path d="M122 728V660" stroke="var(--trunk)" stroke-width="5" stroke-linecap="round" />
		<ellipse cx="122" cy="636" rx="26" ry="40" fill="var(--tree-2)" />
	</g>

	<path d="M448 470H650V716H448Z" fill="var(--wall-side)" />
	<path d="M232 470 342 352 452 470V716H232Z" fill="var(--wall)" />
	<path d="M342 340H556L668 474H464Z" fill="var(--roof)" />
	<path d="M342 340 218 474H238L342 362 446 474H466Z" fill="var(--roof-edge)" />
	<path d="M496 384V304H526V384Z" fill="var(--roof-edge)" />

	<circle class="light" cx="342" cy="444" r="19" fill="var(--color-area-today)" />
	<rect class="light" x="262" y="500" width="66" height="74" rx="6" fill="var(--color-area-kitchen)" />
	<path d="M295 500V520M281 534A14 14 0 0 1 309 534Z" stroke="var(--glow)" stroke-width="2.5" fill="var(--glow)" />
	<rect class="light" x="356" y="500" width="66" height="74" rx="6" fill="var(--color-area-household)" />
	<path d="M389 500V574M356 537H422" stroke="var(--wall)" stroke-width="4" />
	<path d="M262 716V620A8 8 0 0 1 270 612H320A8 8 0 0 1 328 620V716Z" fill="var(--roof)" />
	<circle cx="315" cy="668" r="3.5" fill="var(--glow)" />
	<rect class="light" x="356" y="612" width="66" height="66" rx="6" fill="var(--color-area-electricity)" />
	<path d="M389 678V650M389 662C376 662 370 653 371 642 383 643 389 650 389 662ZM389 656C402 656 408 647 407 636 395 637 389 644 389 656Z" stroke="var(--glow)" stroke-width="2.5" fill="var(--glow)" stroke-linejoin="round" />
	<rect class="light" x="484" y="506" width="62" height="68" rx="6" fill="var(--color-area-data)" />
	<path d="M497 560V544M509 560V534M521 560V540M533 560V524" stroke="var(--glow)" stroke-width="5" stroke-linecap="round" />
	<rect class="light" x="564" y="506" width="62" height="68" rx="6" fill="var(--color-area-water)" />
	<path d="M595 506V574" stroke="var(--wall-side)" stroke-width="4" />
	<path class="light" d="M484 716V626A8 8 0 0 1 492 618H618A8 8 0 0 1 626 626V716Z" fill="var(--color-area-home-mobility)" />
	<path d="M504 698V684A8 8 0 0 1 511 676L520 658A10 10 0 0 1 529 652H581A10 10 0 0 1 590 658L599 676A8 8 0 0 1 606 684V698Z" fill="var(--glow)" />
	<path d="M524 676 531 661H579L586 676Z" fill="var(--color-area-home-mobility)" />
	<circle cx="526" cy="699" r="9" fill="var(--wheel)" /><circle cx="584" cy="699" r="9" fill="var(--wheel)" />

	<path d="M0 724C120 700 240 706 400 712S680 716 800 690V900H0Z" fill="var(--hill-3)" />
	<path d="M0 812C160 770 330 790 480 806S700 802 800 776V900H0Z" fill="var(--hill-4)" />
</svg>

<style>
	.scene {
		--sky-top: #cfe0f2;
		--sky-low: #fdeedd;
		--orb: #ffffff;
		--hill-1: #dbe5e6;
		--hill-2: #b9d3cf;
		--hill-3: #7fb0a7;
		--hill-4: #4f8f85;
		--curve: #0f766a;
		--tree: #3f8579;
		--tree-2: #5c9b90;
		--trunk: #4b5b58;
		--wall: #ffffff;
		--wall-side: #e8ecf0;
		--roof: #39424b;
		--roof-edge: #252c33;
		--glow: #fff4dc;
		--wheel: #252c33;
	}

	:global(html[data-theme='dark']) .scene {
		--sky-top: #0c1320;
		--sky-low: #2a3148;
		--orb: #f1ead8;
		--hill-1: #20304070;
		--hill-2: #1b3a3d;
		--hill-3: #12292b;
		--hill-4: #0c1c1e;
		--curve: #5fd0bc;
		--tree: #1f4f4b;
		--tree-2: #296059;
		--trunk: #0c1c1e;
		--wall: #2d353e;
		--wall-side: #232a32;
		--roof: #12171c;
		--roof-edge: #0c1014;
		--glow: #2a2216;
		--wheel: #0c1014;
	}

	/* The lights come on once, room by room. */
	.light {
		animation: light-on 700ms ease-out backwards;
	}
	.light:nth-of-type(2) { animation-delay: 250ms; }
	.light:nth-of-type(3) { animation-delay: 450ms; }
	.light:nth-of-type(4) { animation-delay: 650ms; }
	.light:nth-of-type(5) { animation-delay: 850ms; }

	@keyframes light-on {
		from { opacity: 0.15; }
	}
</style>
