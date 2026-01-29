<?
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

$arComponentParameters = [
    'PARAMETERS' => [
        'IBLOCK_CARS' => [
            'NAME' => 'Инфоблок автомобилей',
            'TYPE' => 'STRING'
        ],
        'IBLOCK_EMPLOYEES' => [
            'NAME' => 'Инфоблок сотрудников', 
            'TYPE' => 'STRING'
        ],
        'IBLOCK_TRIPS' => [
            'NAME' => 'Инфоблок поездок',
            'TYPE' => 'STRING'
        ],
		'HL_POSITIONS' => [
            'NAME' => 'HL-блок должностей'
            'TYPE' => 'STRING'
        ],
        'HL_CATEGORIES' => [
             'NAME' => 'HL-блок категорий комфорта ',
             'TYPE' => 'STRING'
        ],  
        'CACHE_TIME' => ['DEFAULT' => '3600']




]

];







?>