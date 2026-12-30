import { createRoot } from '@wordpress/element';
import App from './App';

const root = document.getElementById('assomanager-admin');
if (root) {
	createRoot(root).render(<App page={root.dataset.page} />);
}
