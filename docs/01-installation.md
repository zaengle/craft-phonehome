# Installation

## Requirements

This version of the plugin requires Craft CMS 6, which is currently in beta, and PHP 8.5+. For Craft CMS 4 or 5, use version 2.x.

It runs on Craft 6 through `craftcms/yii2-adapter`, which Composer installs with it.

## Installation

```bash
composer require zaengle/craft-phonehome
php artisan craft:plugin:install phonehome
```

or using ddev:

```bash
ddev composer require zaengle/craft-phonehome
ddev artisan craft:plugin:install phonehome
```

## Upgrading a Craft 5 site

Follow [Craft's upgrade guide](https://craftcms.com/docs/6.x/upgrade). Its upgrade tool moves your config files into `config/craft/`, including `phonehome.php`. If you upgrade by hand, move `config/phonehome.php` to `config/craft/phonehome.php`. Until you do, the plugin has no config file settings, so a site whose token is set there rejects every request.

Craft 6 removes the old queue table during the upgrade, so jobs still in the queue are lost.
