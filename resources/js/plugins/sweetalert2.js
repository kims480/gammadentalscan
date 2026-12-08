// main.js
import Vue from 'vue';
import VueSweetalert2 from 'vue-sweetalert2';
 
// If you don't need the styles, do not connect
import 'sweetalert2/dist/sweetalert2.min.css';

const options = {
    confirmButtonColor: '#41b882',
    cancelButtonColor: '#ff7674'
  }
 
Vue.use(VueSweetalert2,options);

// With options, vue-sweetalert2 returns a wrapper that has no .fire(). The app uses both
// this.$swal({...}) and this.$swal.fire({...}), so make the second one the same call.
Vue.swal.fire = Vue.swal;
