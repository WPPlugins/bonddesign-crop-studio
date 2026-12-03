=== Bonddesign Crop Studio ===
Contributors: bonddesign
Tags: crop, media library, thumbnail, image sizes
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Choose a separate crop for each fixed image size in the Media Library. Preview the result and keep the original image.

== Description ==

A wide banner and a square thumbnail often need different parts of the same photo. Bonddesign Crop Studio lets you frame each size separately using the original attachment.

Open **Media > Bonddesign Crop Studio**, choose a photo and pick an image size. Move or resize the frame, check the live preview and select **Save crop**. WordPress uses the new file for that size. The original and the other sizes keep their framing.

Use **Restore default crop** to return the selected size to WordPress’s default framing. If you regenerate thumbnails, the plugin reapplies your saved crops.

The editor lists registered image sizes with both a width and a height. The source image must be available on your server.

== Screenshots ==

1. Frame a thumbnail and check the live preview before saving.
2. Switch to a wide image size and save a different crop of the same photo.

== Installation ==

1. Upload the plugin ZIP on Plugins > Add Plugin and activate it.
2. Open Media > Bonddesign Crop Studio, choose an image and select the size you want to edit.

== Third-party software ==

Cropper.js 2.3.1 by Chen Fengyuan is bundled locally under the MIT license. Its JavaScript and license are in assets/cropperjs. [Upstream source](https://github.com/fengyuanchen/cropperjs/tree/v2.3.1).

== Changelog ==

= 0.3.1 =
* Update Cropper.js to 2.3.1 and adapt the crop editor and preview.

= 0.3.0 =
* Bundle the crop editor, isolate per-size crops and add default crop restoration.
* Read saved selections from version 0.2.0.
