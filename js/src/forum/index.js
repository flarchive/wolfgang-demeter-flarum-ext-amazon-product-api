import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import TextEditor from 'flarum/common/components/TextEditor';
import AmazonProductApiButton from './components/AmazonProductApiButton';

app.initializers.add('wolfgang-demeter-amazon-product-api', () => {
  extend(TextEditor.prototype, 'toolbarItems', function (items) {
    if (!app.forum.attribute('wdCanUseAmazonProductApi')) return;

    items.add('wd-amazon-product-api', <AmazonProductApiButton />, -1);
  });
});
