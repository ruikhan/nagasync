import { configureAxiosLoadBalancer } from '@/utils/loadBalancer';
import axios from 'axios';

window.axios = configureAxiosLoadBalancer(axios);
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
