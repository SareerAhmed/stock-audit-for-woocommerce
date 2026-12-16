/**
 * The 8 reviewer flows (SPEC 10, readme "Testing instructions") over HTTP,
 * against a running site: the same requests the admin screens make. The
 * browser versions are in tests/e2e/ui/.
 *
 */

const { test, expect } = require( '../utils/fixtures' );
const {
	createProduct,
	stockOf,
	ledger,
	waitFor,
	nudgeBackgroundJobs,
	unique,
} = require( '../utils/store' );

const COUNTS = '/ext-sia/v1/counts';

/**
 * First day and last day of this month, as the reports' presets use.
 *
 * @return {{from: string, to: string}} Dates.
 */
function thisMonth() {
	const now = new Date();
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	const last = new Date( now.getFullYear(), now.getMonth() + 1, 0 ).getDate();
	const ym = `${ now.getFullYear() }-${ pad( now.getMonth() + 1 ) }`;
	return { from: `${ ym }-01`, to: `${ ym }-${ pad( last ) }` };
}

/**
 * Creates and opens a count of the given products.
 *
 * @param {import('../utils/fixtures').Api} api   REST client.
 * @param {number[]}                        ids   Products.
 * @param {Object}                          extra More fields (blind, kind ...).
 * @return {Promise<Object>} Count.
 */
function openCount( api, ids, extra = {} ) {
	return api.post(
		COUNTS,
		{
			title: `E2E ${ unique() }`,
			kind: 'partial',
			scope: { product: ids },
			open: true,
			...extra,
		},
		201
	);
}

/**
 * Scans a SKU into a count.
 *
 * @param {import('../utils/fixtures').Api} api  REST client.
 * @param {number}                          id   Count.
 * @param {string}                          code SKU.
 * @param {number}                          qty  Quantity.
 * @param {string}                          mode add (tally) or set.
 * @return {Promise<Object>} Scan result.
 */
function scan( api, id, code, qty, mode ) {
	return api.post( `${ COUNTS }/${ id }/scans`, {
		code,
		qty,
		mode,
		client_uuid: crypto.randomUUID(),
	} );
}

test.describe( 'Reviewer flows over HTTP', () => {
	test( '1. manual change with a reason', async ( { api } ) => {
		const product = await createProduct( api, { stock: 10 } );
		await api.put( `/wc/v3/products/${ product.id }`, {
			stock_quantity: 8,
			ext_sia_reason: 'damaged',
			ext_sia_note: 'Dropped in E2E',
		} );

		expect( await stockOf( api, product.id ) ).toBe( 8 );
		const [ line ] = await ledger( api, { product: product.id } );
		expect( line ).toMatchObject( {
			qty_before: 10,
			qty_change: -2,
			qty_after: 8,
			reason: 'Damaged',
			note: 'Dropped in E2E',
		} );
		expect( line.user ).toBeTruthy();
		expect( line.source ).toBeTruthy();
	} );

	test( '2. bulk adjustment and undo', async ( { api } ) => {
		const a = await createProduct( api, { stock: 10 } );
		const b = await createProduct( api, { stock: 20 } );
		const body = {
			mode: 'remove',
			reason: 'damaged',
			lines: [
				{ product_id: a.id, qty: 2 },
				{ product_id: b.id, qty: 3 },
			],
		};

		const preview = await api.post(
			'/ext-sia/v1/adjustments/preview',
			body
		);
		expect( preview.lines.map( ( l ) => l.after ) ).toEqual( [ 8, 17 ] );
		expect( await stockOf( api, a.id ), 'Preview changes nothing.' ).toBe(
			10
		);

		const adjustment = await api.post(
			'/ext-sia/v1/adjustments',
			body,
			201
		);
		expect( adjustment.status ).toBe( 'applied' );
		expect( [
			await stockOf( api, a.id ),
			await stockOf( api, b.id ),
		] ).toEqual( [ 8, 17 ] );

		const undone = await api.post(
			`/ext-sia/v1/adjustments/${ adjustment.id }/undo`
		);
		expect( undone.status ).toBe( 'undone' );
		expect( [
			await stockOf( api, a.id ),
			await stockOf( api, b.id ),
		] ).toEqual( [ 10, 20 ] );

		const lines = await ledger( api, { product: [ a.id, b.id ] } );
		const undo = lines.filter( ( l ) => l.type === 'adjustment_undo' );
		expect( undo ).toHaveLength( 2 );
		undo.forEach( ( l ) => expect( l.corrects_id ).toBeTruthy() );
		expect(
			lines.filter( ( l ) => l.reason === 'Damaged' && l.qty_change < 0 )
		).toHaveLength( 2 );
	} );

	test( '3. full count with scanning', async ( { api } ) => {
		const product = await createProduct( api, { stock: 5 } );
		const count = await api.post(
			COUNTS,
			{ title: `E2E full ${ unique() }`, kind: 'full', open: true },
			201
		);
		expect( count.status ).toBe( 'open' );
		expect( count.line_count ).toBeGreaterThanOrEqual( 1 );

		try {
			// Tally mode: each scan adds 1.
			for ( let i = 0; i < 3; i++ ) {
				await scan( api, count.id, product.sku, 1, 'add' );
			}
			const lines = await api.get( `${ COUNTS }/${ count.id }/lines`, {
				per_page: 100,
				search: product.sku,
			} );
			const line = lines.find( ( l ) => l.product_id === product.id );
			expect( line.counted_qty ).toBe( 3 );

			const fresh = await api.get( `${ COUNTS }/${ count.id }` );
			expect( fresh.progress ).toBeTruthy();
		} finally {
			await api.post( `${ COUNTS }/${ count.id }/cancel` );
		}
		expect(
			await stockOf( api, product.id ),
			'A cancelled count changes no stock.'
		).toBe( 5 );
	} );

	test( '4. blind count shows no expected stock to counters', async ( {
		api,
		counter,
	} ) => {
		const product = await createProduct( api, { stock: 7 } );
		const count = await openCount( api, [ product.id ], { blind: true } );
		try {
			expect( count.blind ).toBe( true );
			// SPEC 7.3: nothing about expected or current stock reaches the counter.
			const lines = await counter.api.get(
				`${ COUNTS }/${ count.id }/lines`,
				{ mine: 1 }
			);
			expect( lines ).toHaveLength( 1 );
			const result = await scan(
				counter.api,
				count.id,
				product.sku,
				4,
				'set'
			);
			const fresh = await counter.api.get( `${ COUNTS }/${ count.id }` );
			for ( const seen of [ lines[ 0 ], result.line ] ) {
				expect( seen ).not.toHaveProperty( 'stock_quantity' );
				expect( seen ).not.toHaveProperty( 'expected_at_count' );
				expect( seen ).not.toHaveProperty( 'difference' );
			}
			expect( JSON.stringify( [ lines, result, fresh ] ) ).not.toMatch(
				/"(stock_quantity|expected_at_count|recount_expected)"/
			);
			expect( result.line.counted_qty ).toBe( 4 );
		} finally {
			await api.post( `${ COUNTS }/${ count.id }/cancel` );
		}
	} );

	test( '5. recount and approval', async ( { api } ) => {
		const product = await createProduct( api, { stock: 10 } );
		const count = await openCount( api, [ product.id ] );
		try {
			await scan( api, count.id, product.sku, 7, 'set' );
			const finished = await api.post(
				`${ COUNTS }/${ count.id }/finish`
			);
			expect( finished.status, 'A difference asks for a recount.' ).toBe(
				'in_review'
			);
			const [ asked ] = await api.get(
				`${ COUNTS }/${ count.id }/lines`
			);
			expect( asked.status ).toBe( 'recount' );

			await scan( api, count.id, product.sku, 7, 'set' );
			expect(
				( await api.get( `${ COUNTS }/${ count.id }` ) ).status
			).toBe( 'awaiting_approval' );

			const approved = await api.post(
				`${ COUNTS }/${ count.id }/approve`,
				{ accept: 'all' }
			);
			expect( approved.status ).toBe( 'approved' );
			expect(
				await stockOf( api, product.id ),
				'Approving does not change stock yet.'
			).toBe( 10 );
		} finally {
			await api.post( `${ COUNTS }/${ count.id }/cancel` );
		}
	} );

	test( '6. applying and undoing a count', async ( { api, request } ) => {
		const product = await createProduct( api, { stock: 10 } );
		const count = await openCount( api, [ product.id ] );
		await scan( api, count.id, product.sku, 6, 'set' );
		await api.post( `${ COUNTS }/${ count.id }/finish` );
		await scan( api, count.id, product.sku, 6, 'set' );
		await api.post( `${ COUNTS }/${ count.id }/approve`, {
			accept: 'all',
		} );

		await api.post( `${ COUNTS }/${ count.id }/apply` );
		await waitFor( async () => {
			await nudgeBackgroundJobs( request );
			return (
				( await api.get( `${ COUNTS }/${ count.id }` ) ).status ===
				'applied'
			);
		}, 'the count to be applied' );
		expect( await stockOf( api, product.id ) ).toBe( 6 );
		const [ applied ] = await ledger( api, {
			product: product.id,
			type: 'count',
		} );
		expect( applied ).toMatchObject( {
			qty_change: -4,
			qty_after: 6,
			reason: 'Count correction',
		} );

		await api.post( `${ COUNTS }/${ count.id }/undo` );
		await waitFor( async () => {
			await nudgeBackgroundJobs( request );
			return (
				( await api.get( `${ COUNTS }/${ count.id }` ) ).status ===
				'undone'
			);
		}, 'the count to be undone' );
		expect( await stockOf( api, product.id ) ).toBe( 10 );
		const [ undo ] = await ledger( api, {
			product: product.id,
			type: 'count_undo',
		} );
		expect( undo ).toMatchObject( { qty_change: 4, qty_after: 10 } );
	} );

	test( '7. shrinkage report adds up and matches the ledger', async ( {
		api,
	} ) => {
		const month = thisMonth();
		const before = (
			await api.get( '/ext-sia/v1/reports/shrinkage', month )
		).totals;

		const product = await createProduct( api, {
			stock: 10,
			price: '15.00',
		} );
		await api.post(
			'/ext-sia/v1/adjustments',
			{
				mode: 'remove',
				reason: 'damaged',
				lines: [ { product_id: product.id, qty: 2 } ],
			},
			201
		);

		const report = await api.get( '/ext-sia/v1/reports/shrinkage', month );
		expect( report.totals.units - before.units ).toBe( 2 );
		expect( report.totals.retail - before.retail ).toBeCloseTo( 30, 2 );
		expect( report.groups.reason.length ).toBeGreaterThan( 0 );

		// Clicking the figure opens the ledger with these filters: same total.
		const filters = Object.fromEntries(
			new URL( report.totals.ledger_url ).searchParams
		);
		delete filters.page;
		const totals = await api.get( '/ext-sia/v1/ledger/totals', filters );
		expect( totals.count ).toBe( report.totals.lines );
		expect( Math.abs( totals.qty_change ) ).toBe( report.totals.units );
	} );

	test( '8. period report adds up and exports', async ( {
		api,
		request,
	} ) => {
		const month = thisMonth();
		const product = await createProduct( api, { stock: 4 } );
		await api.post(
			'/ext-sia/v1/adjustments',
			{
				mode: 'remove',
				reason: 'damaged',
				lines: [ { product_id: product.id, qty: 1 } ],
			},
			201
		);
		const report = await api.get( '/ext-sia/v1/reports/period', {
			...month,
			all: true,
			per_page: 100,
			orderby: 'opening_value',
		} );

		// Opening + each kind of movement + "Not explained" = closing, for the
		// store and for every row ("moved" is the gross figure, not used here).
		const net = ( row ) =>
			Object.keys( report.movements ).reduce(
				( sum, key ) => sum + row[ key ],
				0
			);
		for ( const row of [ report.totals, ...report.rows ] ) {
			expect( row.opening + net( row ) + row.unexplained ).toBeCloseTo(
				row.closing,
				4
			);
		}
		const mine = report.rows.find(
			( row ) => row.product_id === product.id
		);
		if ( mine ) {
			expect( mine ).toMatchObject( {
				opening: 0,
				closing: 3,
				unexplained: 0,
			} );
		}

		const magic = { csv: null, xlsx: 'PK', pdf: '%PDF' };
		for ( const format of Object.keys( magic ) ) {
			const queued = await api.post(
				'/ext-sia/v1/exports',
				{ report: 'period', format, filters: month },
				202
			);
			const done = await waitFor( async () => {
				await nudgeBackgroundJobs( request );
				const row = await api.get(
					`/ext-sia/v1/exports/${ queued.id }`
				);
				expect( row.status, row.error || '' ).not.toBe( 'failed' );
				return row.status === 'done' && row.download_url ? row : null;
			}, `the ${ format } export` );

			const file = await request.get( done.download_url );
			expect( file.status() ).toBe( 200 );
			const bytes = await file.body();
			if ( magic[ format ] ) {
				expect(
					bytes
						.subarray( 0, magic[ format ].length )
						.toString( 'latin1' )
				).toBe( magic[ format ] );
			} else {
				expect(
					bytes.toString( 'utf8' ).split( '\n' ).length
				).toBeGreaterThan( 1 );
			}
		}
	} );
} );
