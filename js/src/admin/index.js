import app from 'flarum/admin/app';

export { default as extend } from './extend';

app.initializers.add('wolfgang-demeter-amazon-product-api', () => {
  // settings and permissions are registered in ./extend
});
