<?php
namespace MediaWiki\Extension\DataMaps\InteractiveNaps;

use stdClass;

class MapConverter {
    public const SERVICE_NAME = 'DataMaps.InteractiveNapsConverter';

    public function convert( stdClass $fandomData ): stdClass {
        $order = $fandomData->coordinateOrder ?? 'xy';
        $bounds = $fandomData->mapBounds;
        if ( ( $fandomData->origin ?? 'bottom-left' ) === 'bottom-left' ) {
            $bounds = [ $bounds[1], $bounds[0] ];
        }

        $data = (object)[
            'crs' => (object)[
                'order' => $order,
                'topLeft' => $bounds[0],
                'bottomRight' => $bounds[1],
            ],
            'background' => self::cleanFileName( $fandomData->mapImage ),
            'groups' => new stdClass(),
            'categories' => new stdClass(),
            'markers' => new stdClass(),
            'settings' => (object)[
                'enableMarkerClustering' => $fandomData->useMarkerClustering ?? false,
            ],
        ];

        $categories = [];
        foreach ( $fandomData->categories ?? [] as $index => $category ) {
            $categories[] = [
                'data' => $category,
                'index' => $index,
                'order' => $category->listId ?? $index,
            ];
        }
        usort( $categories, static fn ( $a, $b ) => $a['order'] <=> $b['order'] ?: $a['index'] <=> $b['index'] );

        $categoryMap = [];
        foreach ( $categories as $item ) {
            $category = $item['data'];
            $key = self::categoryKey( $category->id );
            $categoryMap[self::idKey( $category->id )] = $key;
            $color = CssColor::normalize( $category->color );
            $group = (object)[
                'name' => $category->name,
                'size' => 30,
            ];
            if ( !empty( $category->icon ) ) {
                $group->icon = self::cleanFileName( $category->icon );
                $group->_inapsPinColor = $color;
            } else {
                $group->pinColor = $color;
            }
            if ( !empty( $category->symbol ) ) {
                $group->pinSymbol = $category->symbol;
                $group->pinSymbolColor = CssColor::normalize( $category->symbolColor );
            }
            if ( $fandomData->markerProgress ?? false ) {
                $group->isCollectible = 'individual';
            }
            $data->groups->$key = $group;
            $data->markers->$key = [];
        }

        foreach ( $fandomData->markers ?? [] as $marker ) {
            $key = $categoryMap[self::idKey( $marker->categoryId )];
            $position = $marker->position;
            $converted = (object)[
                'id' => $marker->id,
                'x' => $order === 'xy' ? $position[0] : $position[1],
                'y' => $order === 'xy' ? $position[1] : $position[0],
                'name' => $marker->popup->title,
            ];
            if ( !empty( $marker->popup->description ) ) {
                $converted->description = $marker->popup->description;
            }
            if ( !empty( $marker->popup->link->url ) ) {
                $converted->article = $marker->popup->link->url . '|' . $marker->popup->link->label;
            }
            if ( !empty( $marker->popup->image ) ) {
                $converted->image = self::cleanFileName( $marker->popup->image );
            }
            if ( !empty( $marker->icon ) ) {
                $converted->icon = self::cleanFileName( $marker->icon );
            }
            $data->markers->$key[] = $converted;
        }

        return $data;
    }

    private static function idKey( string|int|float $id ): string {
        return is_numeric( $id ) ? 'n:' . sprintf( '%.14g', (float)$id ) : 's:' . $id;
    }

    public static function categoryKey( string|int|float $id ): string {
        return 'cat_' . rtrim( strtr( base64_encode( self::idKey( $id ) ), '+/', '-_' ), '=' );
    }

    private static function cleanFileName( string $name ): string {
        $name = trim( $name );
        return str_starts_with( strtolower( $name ), 'file:' ) ? substr( $name, 5 ) : $name;
    }
}
