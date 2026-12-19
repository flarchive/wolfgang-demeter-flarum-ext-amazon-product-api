<?php

namespace WD\AmazonProductApi\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;

class ForumResourceFields
{
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('wdCanUseAmazonProductApi')
                ->get(fn (object $model, Context $context) => $context->getActor()->can('wd-amazon-product-api.post.useAmazonProductApi')),
        ];
    }
}
