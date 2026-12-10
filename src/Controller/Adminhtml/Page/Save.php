<?php // phpcs:ignore SlevomatCodingStandard.TypeHints.DeclareStrictTypes.DeclareStrictTypesMissing

namespace Emico\AttributeLanding\Controller\Adminhtml\Page;

use Emico\AttributeLanding\Api\Data\LandingPageInterface;
use Emico\AttributeLanding\Api\Data\LandingPageInterfaceFactory;
use Emico\AttributeLanding\Api\LandingPageRepositoryInterface;
use Exception;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class Save extends Action
{
    public const ADMIN_RESOURCE = 'Emico_AttributeLanding::Page_save';
    public const ADMIN_RESOURCE_UPDATE = 'Emico_AttributeLanding::Page_update';

    /**
     * @var DataPersistorInterface
     */
    protected $dataPersistor;

    /**
     * @var LandingPageRepositoryInterface
     */
    private $landingPageRepository;

    /**
     * @var DataObjectHelper
     */
    private $dataObjectHelper;

    /**
     * @var LandingPageInterfaceFactory
     */
    private $landingPageFactory;

    /**
     * @param Context $context
     * @param DataPersistorInterface $dataPersistor
     * @param DataObjectHelper $dataObjectHelper
     * @param LandingPageRepositoryInterface $landingPageRepository
     * @param LandingPageInterfaceFactory $landingPageFactory
     */
    public function __construct(
        Context $context,
        DataPersistorInterface $dataPersistor,
        DataObjectHelper $dataObjectHelper,
        LandingPageRepositoryInterface $landingPageRepository,
        LandingPageInterfaceFactory $landingPageFactory,
    ) {
        $this->dataPersistor = $dataPersistor;
        parent::__construct($context);
        $this->landingPageRepository = $landingPageRepository;
        $this->dataObjectHelper = $dataObjectHelper;
        $this->landingPageFactory = $landingPageFactory;
    }

    /**
     * Creating a page requires Page_save, updating an existing page requires Page_update
     *
     * @return bool
     */
    protected function _isAllowed()
    {
        $resource = $this->getRequest()->getParam('page_id') ? self::ADMIN_RESOURCE_UPDATE : self::ADMIN_RESOURCE;

        return $this->_authorization->isAllowed($resource);
    }

    /**
     * Save action
     *
     * @return ResultInterface
     * @throws LocalizedException
     */
    public function execute()
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultRedirectFactory->create();
        /** @phpstan-ignore-next-line */
        $data = $this->getRequest()->getPostValue();
        $data[LandingPageInterface::STORE_ID] = (int)$data[LandingPageInterface::STORE_ID];

        if (!$data) {
            return $resultRedirect->setPath('*/*/');
        }

        $id = $this->getRequest()->getParam('page_id') ?? null;

        if (!$id) {
            $page = $this->landingPageFactory->create();
        } else {
            try {
                $page = $this->landingPageRepository->getByIdWithStore($id, $data[LandingPageInterface::STORE_ID]);
            } catch (NoSuchEntityException $exception) {
                $this->messageManager->addErrorMessage(__('This Page no longer exists.'));
                return $resultRedirect->setPath('*/*/');
            }
        }

        try {
            if ($id) {
                $data['id'] = $id;
            }

            $this->hydrateLandingPage($page, $data);
            $this->landingPageRepository->save($page);

            $this->messageManager->addSuccessMessage(__('You saved the Page.'));
            $this->dataPersistor->clear('emico_attributelanding_page');

            if ($this->getRequest()->getParam('back')) {
                return $resultRedirect->setPath(
                    '*/*/edit',
                    [
                        'page_id' => $page->getPageId(),
                        'store' => $page->getStoreId()
                    ]
                );
            }

            return $resultRedirect->setPath('*/*/');
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (Exception $e) {
            $this->messageManager->addExceptionMessage($e, __('Something went wrong while saving the Page.'));
        }

        $this->dataPersistor->set('emico_attributelanding_page', $data);
        return $resultRedirect->setPath('*/*/edit', ['page_id' => $page->getPageId(), 'store' => $page->getStoreId()]);
    }

    /**
     * @param LandingPageInterface $landingPage
     * @param array $data
     * @return void
     *
     * phpcs:disable Magento2.Security.InsecureFunction.FoundWithAlternative
     */
    protected function hydrateLandingPage(LandingPageInterface $landingPage, array $data)
    {
        $data = $this->normalizeImageField($data, LandingPageInterface::OVERVIEW_PAGE_IMAGE);
        $data = $this->normalizeImageField($data, LandingPageInterface::HEADER_IMAGE);

        $filterAttributes = $data[LandingPageInterface::FILTER_ATTRIBUTES] ?? [];
        $filterAttributes = $this->sanitizeFilterAttributes($filterAttributes);
        $landingPage->setFilterAttributes(serialize($filterAttributes));

        if (empty($data[LandingPageInterface::OVERVIEW_PAGE_ID])) {
            $data[LandingPageInterface::OVERVIEW_PAGE_ID] = null;
        }

        $landingPage->setUrlPath($data[LandingPageInterface::URL_PATH]);
        $data[LandingPageInterface::URL_PATH] = $landingPage->getUrlPath();

        unset($data[LandingPageInterface::FILTER_ATTRIBUTES]);
        $this->dataObjectHelper->populateWithArray($landingPage, $data, LandingPageInterface::class);
    }

    /**
     * @param array $data
     * @param string $field
     * @return array
     */
    private function normalizeImageField(array $data, string $field): array
    {
        if (!isset($data[$field])) {
            $data[$field] = null;
        } elseif (isset($data[$field][0]['file'])) {
            $data[$field] = $data[$field][0]['file'];
        } else {
            $data[$field] = $data[$field][0]['name'];
        }

        return $data;
    }

    /**
     * @param array $filterAttributes
     * @return array
     */
    protected function sanitizeFilterAttributes(array $filterAttributes): array
    {
        $allowedFields = ['attribute', 'value', 'attribute_other', 'attribute_value_other'];
        $sanitizedAttributes = [];
        foreach ($filterAttributes as $filterAttribute) {
            foreach (array_keys($filterAttribute) as $field) {
                // phpcs:disable SlevomatCodingStandard.Functions.StrictCall.StrictParameterMissing
                if (in_array($field, $allowedFields)) {
                    continue;
                }

                unset($filterAttribute[$field]);
            }

            $sanitizedAttributes[] = $filterAttribute;
        }

        return $sanitizedAttributes;
    }
}
