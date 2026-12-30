import { Button, Notice, ToggleControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getModules, setModuleEnabled } from '../api';
import { ErrorNotice, Loading } from './Feedback';
import useResource from './useResource';

/**
 * Enable or disable modules; dependency conflicts are reported by the server.
 *
 * @param {Object}                   props
 * @param {(list: Object[]) => void} props.onChange Called with the up-to-date list.
 */
export default function ModulesList({ onChange }) {
	const { data, error, loading, reload } = useResource(getModules);
	const [busy, setBusy] = useState(false);
	const [failure, setFailure] = useState(null);

	useEffect(() => {
		if (data) {
			onChange?.(data);
		}
	}, [data, onChange]);

	if (loading && !data) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}
	if (data.length === 0) {
		return (
			<Notice status="info" isDismissible={false}>
				{__('Aucun module n’est installé.', 'assomanager')}
			</Notice>
		);
	}

	const toggle = async (module, enabled) => {
		setBusy(true);
		setFailure(null);
		try {
			await setModuleEnabled(module.id, enabled);
			reload();
		} catch (caught) {
			setFailure(caught);
		} finally {
			setBusy(false);
		}
	};

	return (
		<>
			{failure && <ErrorNotice error={failure} />}
			<table className="widefat striped">
				<thead>
					<tr>
						<th scope="col">{__('Module', 'assomanager')}</th>
						<th scope="col">{__('Description', 'assomanager')}</th>
						<th scope="col">{__('Version', 'assomanager')}</th>
						<th scope="col">{__('État', 'assomanager')}</th>
					</tr>
				</thead>
				<tbody>
					{data.map((module) => (
						<tr key={module.id}>
							<td>{module.name}</td>
							<td>{module.description}</td>
							<td>{module.version}</td>
							<td>
								<ToggleControl
									__nextHasNoMarginBottom
									label={
										module.enabled
											? __('Activé', 'assomanager')
											: __('Désactivé', 'assomanager')
									}
									checked={module.enabled}
									disabled={busy}
									onChange={(enabled) =>
										toggle(module, enabled)
									}
								/>
							</td>
						</tr>
					))}
				</tbody>
			</table>
			<Button variant="link" onClick={reload}>
				{__('Actualiser', 'assomanager')}
			</Button>
		</>
	);
}
