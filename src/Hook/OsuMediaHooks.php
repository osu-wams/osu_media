<?php

declare(strict_types=1);

namespace Drupal\osu_media\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\media\MediaInterface;
use Drupal\osu_media\Entity\Bundle\MediaImage;

/**
 * Hooks for OSU Media.
 */
class OsuMediaHooks {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUsageInterface $fileUsage,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Implements hook_entity_bundle_info_alter().
   */
  #[Hook('entity_bundle_info_alter')]
  public function mediaBundleInfoAlter(array &$bundles): void {
    /*
     * Add a bundle wrapper for Media Image to force the Thumbnail alt text to
     * update.
     *
     * Corresponding issues
     * https://www.drupal.org/project/drupal/issues/3232414
     * https://www.drupal.org/project/drupal/issues/2983456
     * https://www.drupal.org/project/drupal/issues/3088168
     */
    if (isset($bundles['media']['image'])) {
      $bundles['media']['image']['class'] = MediaImage::class;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_delete().
   *
   * Uplifted from
   * https://www.drupal.org/project/drupal/issues/3096845#comment-15077229
   */
  #[Hook('media_delete')]
  public function mediaDelete(MediaInterface $media): void {
    $source_value = $media->getSource()->getSourceFieldValue($media);

    if (!$source_value) {
      return;
    }

    $file_storage = $this->entityTypeManager->getStorage('file');
    $file = $file_storage->load($source_value);

    if (!$file instanceof FileInterface) {
      return;
    }

    if ($this->fileUsage->listUsage($file)) {
      return;
    }

    $temporary_max_age = (int) $this->configFactory->get('system.file')->get('temporary_maximum_age');

    if ($temporary_max_age <= 0) {
      return;
    }

    $file->setTemporary();
    $file->setChangedTime($this->time->getRequestTime() - $temporary_max_age - 1);
    $file->save();
  }

}
