<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Application;
use Bitrix\Highloadblock as HL;

class CarRentComponent extends CBitrixComponent
{
    private $employeeId;
    private $positionId;

    public function onPrepareComponentParams($arParams)
    {
        if (isset($arParams['CACHE_TIME'])) {
            $arParams['CACHE_TIME'] = (int)$arParams['CACHE_TIME'];
        } else {
            $arParams['CACHE_TIME'] = 3600;
        }

        if (isset($arParams['IBLOCK_CARS'])) {
            $arParams['IBLOCK_CARS'] = (int)$arParams['IBLOCK_CARS'];
        } else {
            $arParams['IBLOCK_CARS'] = 0;
        }

        if (isset($arParams['IBLOCK_EMPLOYEES'])) {
            $arParams['IBLOCK_EMPLOYEES'] = (int)$arParams['IBLOCK_EMPLOYEES']; // исправлено
        } else {
            $arParams['IBLOCK_EMPLOYEES'] = 0;
        }

        if (isset($arParams['IBLOCK_DRIVERS'])) {
            $arParams['IBLOCK_DRIVERS'] = (int)$arParams['IBLOCK_DRIVERS']; // исправлено
        } else {
            $arParams['IBLOCK_DRIVERS'] = 0;
        }

        if (isset($arParams['IBLOCK_TRIPS'])) {
            $arParams['IBLOCK_TRIPS'] = (int)$arParams['IBLOCK_TRIPS']; // исправлено
        } else {
            $arParams['IBLOCK_TRIPS'] = 0;
        }

        if (isset($arParams['HL_POSITIONS'])) {
            $arParams['HL_POSITIONS'] = (int)$arParams['HL_POSITIONS'];
        } else {
            $arParams['HL_POSITIONS'] = 0;
        }

        if (isset($arParams['HL_CATEGORIES'])) {
            $arParams['HL_CATEGORIES'] = (int)$arParams['HL_CATEGORIES']; // исправлено
        } else {
            $arParams['HL_CATEGORIES'] = 0;
        }

        if (isset($arParams['HL_POSITION_CATEGORIES'])) { // исправлено название
            $arParams['HL_POSITION_CATEGORIES'] = (int)$arParams['HL_POSITION_CATEGORIES'];
        } else {
            $arParams['HL_POSITION_CATEGORIES'] = 0;
        }

        return $arParams;
    }

    public function executeComponent()
    {
        if (!Loader::includeModule('iblock') || !Loader::includeModule('highloadblock')) {
            $this->arResult['ERROR'] = 'Не установлены необходимые модули (iblock, highloadblock)';
            $this->includeComponentTemplate();
            return;
        }

        $this->employeeId = $this->getEmployeeId();
        if (!$this->employeeId) {
            $this->arResult['ERROR'] = 'Сотрудник не найден';
            $this->includeComponentTemplate();
            return;
        }

        $this->positionId = $this->getPositionId();
        if (!$this->positionId) {
            $this->arResult['ERROR'] = 'Должность не найдена';
            $this->includeComponentTemplate();
            return;
        }

        $this->processRequest();

        if (!$this->validateDates()) {
            $this->includeComponentTemplate();
            return;
        }

        $this->getAvailableCars();
        $this->includeComponentTemplate();
    }

    private function getEmployeeId()
{
    global $USER;

    if (!$USER->IsAuthorized()) {
        $this->arResult['ERROR'] = 'Пользователь не авторизован';
        return 0;
    }

    $userId = $USER->GetID();
    $res = CIBlockElement::GetList(
        array(),
        array(
            'IBLOCK_ID' => $this->arParams['IBLOCK_EMPLOYEES'],
            'ACTIVE' => 'Y',
            'PROPERTY_USER_ID' => $userId  // если есть такое свойство
        ),
        false,
        false,
        array('ID', 'NAME', 'PROPERTY_POSITION_ID')
    );

    if ($employee = $res->GetNext()) {
        return (int)$employee['ID'];
    }

    $userEmail = $USER->GetEmail();
    if ($userEmail) {
        $res = CIBlockElement::GetList(
            array(),
            array(
                'IBLOCK_ID' => $this->arParams['IBLOCK_EMPLOYEES'],
                'ACTIVE' => 'Y',
                'PROPERTY_EMAIL' => $userEmail
            ),
            false,
            false,
            array('ID', 'NAME', 'PROPERTY_POSITION_ID')
        );

        if ($employee = $res->GetNext()) {
            return (int)$employee['ID'];
        }
    }

    $this->arResult['ERROR'] = 'Сотрудник не найден для текущего пользователя';
    return 0;
}
    private function getPositionId()
    {
        if (!$this->employeeId) {
            return 0;
        }

        $res = CIBlockElement::GetList(
            array(),
            array(
                'IBLOCK_ID' => $this->arParams['IBLOCK_EMPLOYEES'],
                'ID' => $this->employeeId
            ),
            false,
            false,
            array('ID', 'PROPERTY_POSITION_ID')
        );

        if ($employee = $res->GetNext()) {
            if (isset($employee['PROPERTY_POSITION_ID_VALUE'])) {
                return (int)$employee['PROPERTY_POSITION_ID_VALUE'];
            }
        }

        return 0;
    }

    private function getAllowedCategoryIds()
    {
        $categoryIds = array();

        if (!$this->positionId) {
            return $categoryIds;
        }

        $hlBlock = HL\HighloadBlockTable::getById($this->arParams['HL_POSITION_CATEGORIES'])->fetch();
        if (!$hlBlock) {
            return $categoryIds;
        }

        $entity = HL\HighloadBlockTable::compileEntity($hlBlock);
        $entityClass = $entity->getDataClass();

        $res = $entityClass::getList(array(
            'select' => array('UF_CATEGORY_ID'),
            'filter' => array('UF_POSITION_ID' => $this->positionId), // исправлено
            'order' => array('ID' => 'ASC')
        ));

        while ($item = $res->fetch()) {
            if (isset($item['UF_CATEGORY_ID'])) {
                $categoryIds[] = (int)$item['UF_CATEGORY_ID'];
            }
        }

        return $categoryIds;
    }

    private function processRequest()
    {
        $request = Application::getInstance()->getContext()->getRequest();

        $this->arResult['REQUEST'] = array(
            'DATE_START' => $request->get('date_start'),
            'DATE_END' => $request->get('date_end'),
            'TIME_START' => $request->get('time_start'),
            'TIME_END' => $request->get('time_end')
        );
    }

    private function validateDates()
    {
        $request = $this->arResult['REQUEST'];

        if (!$request['DATE_START'] || !$request['DATE_END']) {
            $this->arResult['ERROR'] = 'Не указаны даты начала и окончания поездки';
            return false;
        }

        try {
            $timeStart = $request['TIME_START'];
            if (!$timeStart) {
                $timeStart = '00:00';
            }

            $timeEnd = $request['TIME_END'];
            if (!$timeEnd) {
                $timeEnd = '23:59';
            }
            
            $dateTimeStart = $request['DATE_START'] . ' ' . $timeStart;
            $dateTimeEnd = $request['DATE_END'] . ' ' . $timeEnd;
            
            $this->arResult['DATETIME_START'] = new DateTime($dateTimeStart, 'Y-m-d H:i');
            $this->arResult['DATETIME_END'] = new DateTime($dateTimeEnd, 'Y-m-d H:i');

            if ($this->arResult['DATETIME_START'] >= $this->arResult['DATETIME_END']) {
                $this->arResult['ERROR'] = 'Дата начала должна быть раньше даты окончания';
                return false;
            }

        } catch (\Exception $e) {
            $this->arResult['ERROR'] = 'Неверный формат даты. Используйте формат: ГГГГ-ММ-ДД ЧЧ:ММ';
            return false;
        }
        
        return true;
    }

    private function getAvailableCars()
    {
        $allowedCategoryIds = $this->getAllowedCategoryIds();

        if (empty($allowedCategoryIds)) {
            $this->arResult['ERROR'] = 'Для вашей должности нет доступных категорий автомобилей';
            return;
        }

        $cars = $this->getCarsByCategories($allowedCategoryIds);

        if (empty($cars)) {
            $this->arResult['CARS'] = array();
            $this->arResult['MESSAGE'] = 'Нет доступных автомобилей в разрешенных категориях';
            return;
        }

        $busyCarIds = $this->getBusyCars();

        $this->arResult['CARS'] = array();
        foreach ($cars as $car) {
            if (!in_array($car['ID'], $busyCarIds)) {
                $this->arResult['CARS'][] = $car;
            }
        }

        if (empty($this->arResult['CARS'])) {
            $this->arResult['MESSAGE'] = 'На указанный период нет свободных автомобилей';
        }
    }

    private function getCarsByCategories($categoryIds)
    {
        $cars = array();
        
        $filter = array(
            'IBLOCK_ID' => $this->arParams['IBLOCK_CARS'],
            'ACTIVE' => 'Y',
            'PROPERTY_CATEGORY_ID' => $categoryIds
        );

        $res = CIBlockElement::GetList(
            array('NAME' => 'ASC'),
            $filter,
            false,
            false,
            array('ID', 'NAME', 'PROPERTY_MODEL', 'PROPERTY_LICENSE_PLATE', 'PROPERTY_CATEGORY_ID', 'PROPERTY_DRIVER_ID')
        );

        while ($item = $res->GetNext()) {
            $carId = (int)$item['ID'];

            $categoryId = 0;
            if (isset($item['PROPERTY_CATEGORY_ID_VALUE'])) {
                $categoryId = (int)$item['PROPERTY_CATEGORY_ID_VALUE'];
            }

            $driverId = 0;
            if (isset($item['PROPERTY_DRIVER_ID_VALUE'])) {
                $driverId = (int)$item['PROPERTY_DRIVER_ID_VALUE'];
            }

            $category = $this->getCategoryInfo($categoryId);
            $driver = $this->getDriverInfo($driverId);

            $cars[] = array(
                'ID' => $carId,
                'NAME' => $item['NAME'],
                'MODEL' => $item['PROPERTY_MODEL_VALUE'],
                'LICENSE_PLATE' => $item['PROPERTY_LICENSE_PLATE_VALUE'],
                'CATEGORY' => $category,
                'DRIVER' => $driver,
                'CATEGORY_ID' => $categoryId
            );
        }

        return $cars;
    }

    private function getCategoryInfo($categoryId)
    {
        if (!$categoryId) {
            return array('NAME' => 'Не указана');
        }

        $hlBlock = HL\HighloadBlockTable::getById($this->arParams['HL_CATEGORIES'])->fetch();
        if (!$hlBlock) {
            return array('NAME' => 'HL-блок категорий не найден');
        }

        $entity = HL\HighloadBlockTable::compileEntity($hlBlock);
        $entityClass = $entity->getDataClass();

        $category = $entityClass::getById($categoryId)->fetch();

        if ($category) {
            return array(
                'ID' => $categoryId,
                'NAME' => $category['UF_NAME']
            );
        }

        return array('NAME' => 'Категория не найдена');
    }

    private function getDriverInfo($driverId)
    {
        if (!$driverId) {
            return null;
        }

        $res = CIBlockElement::GetList(
            array(),
            array(
                'IBLOCK_ID' => $this->arParams['IBLOCK_DRIVERS'],
                'ID' => $driverId,
                'ACTIVE' => 'Y'
            ),
            false,
            false,
            array('ID', 'NAME', 'PROPERTY_PHONE')
        );

        if ($driver = $res->GetNext()) {
            $driverData = array(
                'ID' => $driverId,
                'NAME' => $driver['NAME'],
                'PHONE' => $driver['PROPERTY_PHONE_VALUE']
            );

            return $driverData;
        }

        return null;
    }

    private function getBusyCars()
    {
        $busyCarIds = array();

        $filter = array(
            'IBLOCK_ID' => $this->arParams['IBLOCK_TRIPS'],
            'ACTIVE' => 'Y',
            '<=PROPERTY_DATE_START' => $this->arResult['DATETIME_END']->format('Y-m-d H:i:s'),
            '>=PROPERTY_DATE_END' => $this->arResult['DATETIME_START']->format('Y-m-d H:i:s'),
            '!PROPERTY_STATUS' => array('CANCELLED', 'COMPLETED')
        );

        $res = CIBlockElement::GetList(
            array(),
            $filter,
            false,
            false,
            array('PROPERTY_CAR_ID')
        );

        while ($item = $res->GetNext()) {
            if (isset($item['PROPERTY_CAR_ID_VALUE']) && $item['PROPERTY_CAR_ID_VALUE']) {
                $busyCarIds[] = (int)$item['PROPERTY_CAR_ID_VALUE'];
            }
        }

        return array_unique($busyCarIds);
    }

    private function getCurrentEmployeeInfo()
    {
        if (!$this->employeeId) {
            return array();
        }

        $res = CIBlockElement::GetList(
            array(),
            array(
                'IBLOCK_ID' => $this->arParams['IBLOCK_EMPLOYEES'],
                'ID' => $this->employeeId
            ),
            false,
            false,
            array('ID', 'NAME', 'PROPERTY_EMAIL', 'PROPERTY_PHONE', 'PROPERTY_POSITION_ID')
        );

        if ($employee = $res->GetNext()) {
            $positionId = 0;
            if (isset($employee['PROPERTY_POSITION_ID_VALUE'])) {
                $positionId = (int)$employee['PROPERTY_POSITION_ID_VALUE'];
            }

            $position = $this->getPositionInfo($positionId);

            $employeeData = array(
                'ID' => (int)$employee['ID'],
                'NAME' => $employee['NAME'],
                'POSITION' => $position
            );

            if (isset($employee['PROPERTY_EMAIL_VALUE'])) {
                $employeeData['EMAIL'] = $employee['PROPERTY_EMAIL_VALUE'];
            }

            if (isset($employee['PROPERTY_PHONE_VALUE'])) {
                $employeeData['PHONE'] = $employee['PROPERTY_PHONE_VALUE'];
            }

            return $employeeData;
        }

        return array();
    }

    private function getPositionInfo($positionId)
    {
        if (!$positionId) {
            return array('NAME' => 'Должность не указана');
        }

        $hlBlock = HL\HighloadBlockTable::getById($this->arParams['HL_POSITIONS'])->fetch();
        if (!$hlBlock) {
            return array('NAME' => 'HL-блок должностей не найден');
        }

        $entity = HL\HighloadBlockTable::compileEntity($hlBlock);
        $entityClass = $entity->getDataClass();

        $position = $entityClass::getById($positionId)->fetch();

        if ($position) {
            return array(
                'ID' => $positionId,
                'NAME' => $position['UF_NAME']
            );
        }

        return array('NAME' => 'Должность не найдена');
    }
}