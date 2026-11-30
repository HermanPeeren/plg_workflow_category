/**
 * Sign in to the administrator, once per spec run.
 *
 * The credentials come from `cypress.env.json`, which is git-ignored, and are
 * never written into a spec. `cy.session` caches the cookies, so the login
 * form is filled in once rather than before every test.
 */
Cypress.Commands.add('loginToAdmin', () => {
  const user = Cypress.env('adminUser');
  const password = Cypress.env('adminPassword');

  cy.session(
    ['joomla-admin', user],
    () => {
      cy.visit('/administrator/index.php');

      cy.get('#mod-login-username').type(user);
      cy.get('#mod-login-password').type(password, { log: false });
      cy.get('#btn-login-submit').click();

      cy.get('#sidebarmenu, .header', { timeout: 20000 }).should('exist');
    },
    {
      validate() {
        cy.request('/administrator/index.php').its('status').should('eq', 200);
      },
    },
  );
});

/**
 * Set up the workflows, categories and plugin options the specs need
 * (tools/setup-test-site.php) and yield their IDs.
 */
Cypress.Commands.add('setupSite', () => cy.exec('php tools/setup-test-site.php').then((result) => JSON.parse(result.stdout)));

/**
 * An article's category, stage and workflow, read from the database.
 */
Cypress.Commands.add('articleState', (id) => cy.exec(`php tests/cypress/tools/article-state.php ${id}`).then((result) => JSON.parse(result.stdout)));

/**
 * The plugin's extension id and parameters.
 */
Cypress.Commands.add('pluginState', () => cy.exec('php tests/cypress/tools/article-state.php plugin').then((result) => JSON.parse(result.stdout)));

/**
 * Choose a value in a select, also one that is hidden behind a fancy-select.
 */
Cypress.Commands.add('chooseOption', (selector, value) => {
  cy.get(selector).then(($select) => {
    const select = $select[0];
    const values = [].concat(value).map(String);

    Array.from(select.options).forEach((option) => {
      option.selected = values.includes(option.value);
    });

    select.dispatchEvent(new Event('change', { bubbles: true }));
  });
});

/**
 * Run a toolbar task (article.apply, plugin.save, ...) as the toolbar button does.
 */
Cypress.Commands.add('submitTask', (task) => {
  // Mark this page, so we know when the next one has loaded.
  cy.window().then((win) => {
    win.beforeSubmit = true;
    win.Joomla.submitbutton(task);
  });
  cy.window({ timeout: 20000 }).should((win) => {
    expect(win.beforeSubmit).to.be.undefined;
    expect(win.document.readyState).to.eq('complete');
  });
});

/**
 * The ID of the item in the edit form that is open now.
 */
Cypress.Commands.add('editedId', () => cy.get('#jform_id, input[name="jform[id]"]').first().invoke('val').then((id) => Number(id)));
