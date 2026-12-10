import './bootstrap';
import './tasks';
import { startClock } from './clock';

import Alpine from 'alpinejs';

startClock();

window.Alpine = Alpine;

Alpine.start();
