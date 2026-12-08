<?php
declare(strict_types=1);
namespace App;

/** SOAP document/literal operation handler. */
final readonly class SoapOrders
{
    public function __construct(private OrderRepository $orders) {}
    public function CreateOrder(object $request): array
    {
        try {
            return ['id' => $this->orders->create(OrderInput::normalize($request))];
        } catch (ApiException $error) {
            throw new \SoapFault('Client', $error->getMessage());
        } catch (\Throwable $error) {
            error_log($error::class);
            throw new \SoapFault('Server', 'Could not create order');
        }
    }
}
