/**
 * Stock Audit admin pages. The pages are rendered on the server with
 * WordPress admin markup; this adds what plain HTML cannot do: forms that
 * call the REST API, dialogs, enhanced selects, help tips, export progress
 * and the few page-specific helpers.
 */
import start from './behaviors';
import adjustForms from './adjust';
import transferForm from './transfer';
import countForm from './count-form';
import countDetail from './count-detail';
import anomalies from './anomalies';
import tips from './tips';
import './admin.scss';

start();
adjustForms();
transferForm();
countForm();
countDetail();
anomalies();
tips();
