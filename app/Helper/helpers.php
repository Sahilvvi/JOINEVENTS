<?php
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

if (! function_exists('view')) {
    /**
     * Get the evaluated view contents for the given view.
     *
     * @param  string|null  $view
     * @param  \Illuminate\Contracts\Support\Arrayable|array  $data
     * @param  array  $mergeData
     * @return \Illuminate\Contracts\View\View|\Illuminate\Contracts\View\Factory
     */
    function view($view = null, $data = [], $mergeData = [])
    {
        if(checkPrefix())
            return response()->json(['data' => $data, 'status' => true]);

        $factory = app(ViewFactory::class);

        if (func_num_args() === 0) {
            return $factory;
        }

        return $factory->make($view, $data, $mergeData);
    }
}


if (!function_exists('getStorageImageBig')) {
    /**
     * Get the big version of thumbnail image (converts .webp to _big.jpg)
     * 
     * @param string $imagePath The thumbnail path (e.g., "events/December2025/1765267779MAcr9W9bsc.webp")
     * @return string The big image URL
     */
    function getStorageImageBig($imagePath)
    {
        if (empty($imagePath)) {
            return '';
        }
        
        $storageDisk = config('filesystems.default'); // Get default storage disk
        
        // Only convert .webp to _big.webp if _big is not already present
        if (strpos($imagePath, '_big') == false) {
            // Convert .webp to _big.webp
            // Example: "events/December2025/1765267779MAcr9W9bsc.webp" -> "events/December2025/1765267779MAcr9W9bsc_big.webp"
            $bigImagePath = preg_replace('/\.webp$/i', '_big.webp', $imagePath);
            
            // Check if the _big version exists, if not fall back to original
            if ($storageDisk === 's3') {
                if (!Storage::disk('s3')->exists($bigImagePath)) {
                    // Fall back to original image path if _big version doesn't exist
                    $bigImagePath = $imagePath;
                }
            } else {
                $bigImageFilePath = public_path('/storage/' . $bigImagePath);
                if (!File::exists($bigImageFilePath)) {
                    // Fall back to original image path if _big version doesn't exist
                    $bigImagePath = $imagePath;
                }
            }
        } else {
            // If _big is already present, use the path as is
            $bigImagePath = $imagePath;
        }
        
        if ($storageDisk === 's3') {
            return getFile($bigImagePath);
        } else {
            return asset('/storage/' . $bigImagePath);
        }
    }
}