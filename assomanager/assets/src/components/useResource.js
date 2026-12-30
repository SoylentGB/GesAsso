import { useCallback, useEffect, useState } from '@wordpress/element';

/**
 * Load a REST resource and expose a reload function.
 *
 * @param {() => Promise<Object>} loader Function returning a promise.
 * @return {{data: ?Object, error: ?Error, loading: boolean, reload: () => void}} State.
 */
export default function useResource(loader) {
	const [state, setState] = useState({
		data: null,
		error: null,
		loading: true,
	});
	const load = useCallback(() => {
		let cancelled = false;
		setState((previous) => ({ ...previous, error: null, loading: true }));
		loader().then(
			(data) =>
				!cancelled && setState({ data, error: null, loading: false }),
			(error) =>
				!cancelled && setState({ data: null, error, loading: false })
		);
		return () => {
			cancelled = true;
		};
	}, [loader]);
	useEffect(load, [load]);
	return { ...state, reload: load };
}
