import { initLogin } from './auth.js';
import { initProfile, initSettings, initUsers } from './account.js';
import { initProjectShow, initProjects } from './projects.js';
import { initOrderShow, initOrders } from './orders.js';
import { initExpenseShow, initExpenses } from './expenses.js';
import { initRefundShow, initReturns, initReturnShow } from './returns.js';
import { initShipments } from './shipments.js';
import { initInventory } from './inventory.js';
import { initDamageReports, initDamageShow } from './losses.js';
import { initFinance } from './finance.js';
import { initProjectReports } from './reports.js';
import { initDailyTasks } from './tasks.js';
import { initDashboard } from './dashboard.js';
import { initUiKit } from './ui-kit.js';

const pages = {
    dashboard: initDashboard,
    login: initLogin,
    users: initUsers,
    settings: initSettings,
    profile: initProfile,
    'projects-index': initProjects,
    'project-show': initProjectShow,
    'orders-index': initOrders,
    'order-show': initOrderShow,
    'expenses-index': initExpenses,
    'expense-show': initExpenseShow,
    shipments: initShipments,
    returns: initReturns,
    'return-show': initReturnShow,
    'refund-show': initRefundShow,
    inventory: initInventory,
    'damage-reports': initDamageReports,
    'damage-show': initDamageShow,
    finance: initFinance,
    'project-reports': initProjectReports,
    'daily-tasks': initDailyTasks,
    'ui-kit': initUiKit,
};

/**
 * @param {string} page
 */
export function initPage(page) {
    pages[page]?.();
}
