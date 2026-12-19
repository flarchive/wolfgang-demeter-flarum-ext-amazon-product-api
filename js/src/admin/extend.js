import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';

const COUNTRIES = ['ca', 'de', 'es', 'fr', 'it', 'uk', 'us'];

const admin = new Extend.Admin()
  .setting(() => ({
    setting: 'wd-amazon-product-api.accessKey',
    type: 'text',
    label: app.translator.trans('wd-amazon-product-api.admin.settings.access_key'),
  }))
  .setting(() => ({
    setting: 'wd-amazon-product-api.secretKey',
    type: 'password',
    label: app.translator.trans('wd-amazon-product-api.admin.settings.secret_key'),
  }))
  .customSetting(() => (
    <div className="Form-group">
      <label>{app.translator.trans('wd-amazon-product-api.admin.settings.partner_tag_title')}</label>
      <div className="helpText">
        {app.translator.trans('wd-amazon-product-api.lib.help_text', {
          a: <a href="https://webservices.amazon.com/paapi5/documentation/register-for-pa-api.html" target="_blank" rel="noopener" />,
        })}
      </div>
    </div>
  ));

COUNTRIES.forEach((country) => {
  admin.setting(() => ({
    setting: `wd-amazon-product-api.partnerTag.${country}`,
    type: 'text',
    label: app.translator.trans(`wd-amazon-product-api.lib.partner_tag.${country}`),
    placeholder: app.translator.trans('wd-amazon-product-api.admin.settings.partner_tag_placeholder'),
  }));
});

admin.permission(
  () => ({
    icon: 'fab fa-amazon',
    label: app.translator.trans('wd-amazon-product-api.admin.permissions.use_amazon_product_api'),
    permission: 'wd-amazon-product-api.post.useAmazonProductApi',
  }),
  'start'
);

export default [admin];
