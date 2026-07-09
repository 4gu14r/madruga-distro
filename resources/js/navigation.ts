export const navigation = [
    {
        label: 'Dashboard',
        route: 'dashboard',
    },
    { label: 'supplier.navigation', route: 'suppliers.index', permission: 'supplier.action.list' },
    { label: 'product.navigation', route: 'products.index', permission: 'product.action.list' },
    { label: 'transition.navigation', route: 'transitions.index', permission: 'transition.action.list' },
    { label: 'stock.navigation', route: 'stocks.index', permission: 'stock.action.list' }
];