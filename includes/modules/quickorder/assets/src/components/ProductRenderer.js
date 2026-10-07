import ProductRow from './ProductRow';
import ProductCard from './ProductCard';
import VariableProductRow from './VariableProductRow';
import VariableProductCard from './VariableProductCard';

function isMatrixParent(product) {
    return product?.type === 'variable' && product?.is_variable_parent === true && product?.variation_display_mode !== 'flat';
}

/**
 * Shared product dispatch for flat/grouped and desktop/mobile render paths.
 *
 * @param {{product: Object, mobile?: boolean}} props Renderer props.
 * @returns {JSX.Element} Product renderer.
 */
export default function ProductRenderer({ product, mobile = false }) {
    if (isMatrixParent(product)) {
        return mobile ? <VariableProductCard product={product} /> : <VariableProductRow product={product} />;
    }
    return mobile ? <ProductCard product={product} /> : <ProductRow product={product} />;
}
