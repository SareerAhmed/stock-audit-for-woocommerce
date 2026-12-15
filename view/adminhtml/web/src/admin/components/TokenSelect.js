/**
 * Multi-select from a fixed list of options, as tokens.
 */
import { FormTokenField } from '@wordpress/components';

/**
 * @param {Object}   props
 * @param {string}   props.label    Field label.
 * @param {Array}    props.options  Array of { value, label }.
 * @param {Array}    props.value    Selected values.
 * @param {Function} props.onChange Called with the new values.
 */
export default function TokenSelect( { label, options, value, onChange } ) {
	const toLabel = {};
	const toValue = {};
	options.forEach( ( option ) => {
		toLabel[ option.value ] = option.label;
		toValue[ option.label ] = option.value;
	} );
	return (
		<FormTokenField
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			value={ value.map( ( v ) => toLabel[ v ] || String( v ) ) }
			suggestions={ options.map( ( option ) => option.label ) }
			onChange={ ( tokens ) =>
				onChange(
					tokens
						.map(
							( token ) =>
								toValue[
									typeof token === 'string'
										? token
										: token.value
								]
						)
						.filter( ( v ) => v !== undefined )
				)
			}
			__experimentalExpandOnFocus
			__experimentalShowHowTo={ false }
		/>
	);
}
