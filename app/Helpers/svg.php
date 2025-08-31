                 <?php
            if (! function_exists('app_svg')) {
                function app_svg($name, $class = '')
                {
                    $icons = include resource_path('views/partials/svgfiles.php');
                    if (!isset($icons[$name])){
                        return '';
                    }

                    return str_replace('class="', 'class="' . $class . ' ', $icons[$name]);
                }
            }
