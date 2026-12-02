/**
 * The Workflow - Category plugin on a real site.
 *
 * tools/setup-test-site.php gives the site a workflow "Editorial [test]" (Draft → Review
 * → Published) in which the plugin works, with Draft as start category, and leaves the
 * Basic Workflow alone: there the plugin must do nothing.
 */
describe('Workflow - Category', () => {
  let site;

  before(() => {
    cy.setupSite().then((ids) => {
      site = ids;
    });
  });

  beforeEach(() => {
    cy.loginToAdmin();
  });

  /**
   * A new article in the given category, saved with "Save"; yields its ID.
   */
  const newArticle = (name, catid) => {
    const title = `${name} ${Date.now()}`;

    cy.visit('/administrator/index.php?option=com_content&task=article.add');
    cy.get('#jform_title').type(title);
    cy.chooseOption('#jform_catid', catid);
    cy.submitTask('article.apply');
    cy.get('#system-message-container').should('contain.text', 'Article saved');

    return cy.editedId();
  };

  const editArticle = (id) => {
    cy.visit(`/administrator/index.php?option=com_content&task=article.edit&id=${id}`);
    cy.get('#jform_title').should('exist');
  };

  const closeArticle = () => {
    cy.submitTask('article.cancel');
    cy.get('#articleList, .alert, joomla-alert').should('exist');
  };

  describe('the plugin form', () => {
    it('refuses a workflow that is both included and excluded', () => {
      cy.pluginState().then((plugin) => {
        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${plugin.extension_id}`);
        cy.chooseOption('#jform_params_workflows_included', [site.workflow]);
        cy.chooseOption('#jform_params_workflows_excluded', [site.workflow]);
        cy.submitTask('plugin.apply');

        cy.get('#system-message-container').should('contain.text', 'cannot be both included and excluded');
        cy.get('#system-message-container').should('contain.text', 'Editorial [test]');

        // Nothing was stored.
        cy.pluginState().its('params').should('not.contain', '"workflows_excluded":["');

        cy.submitTask('plugin.cancel');
      });
    });

    it('refuses a start category of another workflow', () => {
      cy.pluginState().then((plugin) => {
        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${plugin.extension_id}`);
        cy.get('a[href="#attrib-start"], button[aria-controls="attrib-start"]').first().click();
        cy.get('select[name$="[category]"]').first().then(($select) => {
          cy.chooseOption(`#${$select.attr('id')}`, site.categories.Other);
        });
        cy.submitTask('plugin.apply');

        cy.get('#system-message-container').should('contain.text', 'does not belong to that workflow');

        cy.submitTask('plugin.cancel');
      });
    });

    it('lists the workflows by name', () => {
      cy.pluginState().then((plugin) => {
        cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${plugin.extension_id}`);
        cy.get('#jform_params_workflows_included option').should('contain.text', 'Editorial [test]');
        cy.get('#jform_params_workflows_included option').should('contain.text', 'Basic Workflow');
        cy.submitTask('plugin.cancel');
      });
    });
  });

  describe('in a workflow the plugin works in', () => {
    it('puts a new article in the start category', () => {
      newArticle('Start category test', site.categories.Blog).then((id) => {
        cy.articleState(id).then((article) => {
          expect(Number(article.workflow_id)).to.eq(site.workflow);
          expect(Number(article.catid)).to.eq(site.categories.Draft);
        });
        closeArticle();
      });
    });

    it('makes the category read-only and undoes a change', () => {
      newArticle('Read-only test', site.categories.Draft).then((id) => {
        closeArticle();
        editArticle(id);

        cy.get('#jform_catid').should('satisfy', ($el) => $el[0].disabled || $el[0].readOnly || $el.attr('readonly') !== undefined);
        cy.get('body').should('contain.text', 'In this workflow the category is set by transitions');

        // A change that comes in anyway (another form, a crafted request) is undone:
        // post the form with another category than the read-only field holds.
        cy.get('#item-form').then(($form) => {
          $form.find('[name="jform[catid]"]').remove();
          $form.append(`<input type="hidden" name="jform[catid]" value="${site.categories.Blog}">`);
        });
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'set by transitions');

        cy.articleState(id).its('catid').then((catid) => {
          expect(Number(catid)).to.eq(site.categories.Draft);
        });
        closeArticle();
      });
    });

    it('moves the article with a transition', () => {
      newArticle('Transition test', site.categories.Draft).then((id) => {
        cy.chooseOption('#jform_transition', site.transitions['Submit [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'Article saved');

        cy.articleState(id).then((article) => {
          expect(Number(article.stage_id)).to.eq(site.stages.Review);
          expect(Number(article.catid)).to.eq(site.categories.Review);
        });
        closeArticle();
      });
    });

    it('lets a user in a chooser group choose the category with the transition', () => {
      newArticle('Choose test', site.categories.Draft).then((id) => {
        cy.chooseOption('#jform_transition', site.transitions['Submit [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'Article saved');

        // In Review, the Super User may choose the category with "Publish".
        cy.get('#jform_catid').should('not.be.disabled');
        cy.get('body').should('contain.text', 'You may choose it yourself');

        cy.chooseOption('#jform_catid', site.categories.Blog);
        cy.chooseOption('#jform_transition', site.transitions['Publish [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'Article saved');

        cy.articleState(id).then((article) => {
          expect(Number(article.stage_id)).to.eq(site.stages.Published);
          expect(Number(article.catid)).to.eq(site.categories.Blog);
        });
        closeArticle();
      });
    });

    it('applies the transition category when the chooser does not choose', () => {
      newArticle('No choice test', site.categories.Draft).then((id) => {
        cy.chooseOption('#jform_transition', site.transitions['Submit [test]']);
        cy.submitTask('article.apply');
        cy.chooseOption('#jform_transition', site.transitions['Publish [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'Article saved');

        cy.articleState(id).its('catid').then((catid) => {
          expect(Number(catid)).to.eq(site.categories.Published);
        });
        closeArticle();
      });
    });

    it('refuses a chosen category outside the categories to choose from', () => {
      newArticle('Outside choice test', site.categories.Draft).then((id) => {
        cy.chooseOption('#jform_transition', site.transitions['Submit [test]']);
        cy.submitTask('article.apply');

        cy.chooseOption('#jform_catid', site.categories.Uncategorised);
        cy.chooseOption('#jform_transition', site.transitions['Publish [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'cannot be chosen with this transition');

        cy.articleState(id).its('catid').then((catid) => {
          expect(Number(catid)).to.eq(site.categories.Published);
        });
        closeArticle();
      });
    });

    it('refuses a chosen category that is trashed', () => {
      newArticle('Trashed choice test', site.categories.Draft).then((id) => {
        cy.chooseOption('#jform_transition', site.transitions['Submit [test]']);
        cy.submitTask('article.apply');

        // The field doesn't offer a trashed category: post it as a crafted request would.
        cy.get('#item-form').then(($form) => {
          $form.find('[name="jform[catid]"]').remove();
          $form.append(`<input type="hidden" name="jform[catid]" value="${site.categories.Trashed}">`);
        });
        cy.chooseOption('#jform_transition', site.transitions['Publish [test]']);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'cannot be chosen with this transition');

        cy.articleState(id).its('catid').then((catid) => {
          expect(Number(catid)).to.eq(site.categories.Published);
        });
        closeArticle();
      });
    });

    /*
     * Joomla does not load the workflow plugins for a batch move (AdminModel::batchMove()
     * imports only the content and system plugins), so the plugin cannot stop one on the
     * server; see "Known limits" in docs/development.md. It disables the category of the
     * batch dialog instead, as core's own category plugin does.
     */
    it('disables the category in the batch dialog', () => {
      newArticle('Batch test', site.categories.Draft).then((id) => {
        closeArticle();

        cy.visit('/administrator/index.php?option=com_content&view=articles&filter[search]=id:' + id);
        cy.get('input[name="cid[]"]').first().check({ force: true });
        cy.get('#status-group-children-batch button').click({ force: true });
        cy.get('#batch-category-id').should('be.disabled');
      });
    });
  });

  describe('in a workflow the plugin does not work in', () => {
    it('leaves the category editable and keeps a change', () => {
      newArticle('Basic workflow test', site.categories.Uncategorised).then((id) => {
        cy.articleState(id).then((article) => {
          expect(Number(article.workflow_id)).to.eq(1);
          expect(Number(article.catid)).to.eq(site.categories.Uncategorised);
        });

        cy.get('#jform_catid').should('not.be.disabled');
        cy.chooseOption('#jform_catid', site.categories.Other);
        cy.submitTask('article.apply');
        cy.get('#system-message-container').should('contain.text', 'Article saved');

        cy.articleState(id).its('catid').then((catid) => {
          expect(Number(catid)).to.eq(site.categories.Other);
        });
        closeArticle();
      });
    });

    it('does not add its actions to the transitions of that workflow', () => {
      cy.visit('/administrator/index.php?option=com_workflow&view=transitions&workflow_id=1&extension=com_content.article');
      cy.get('a[href*="task=transition.edit"]').first().click();
      cy.get('#jform_title').should('exist');
      cy.get('#jform_options_category_id').should('not.exist');
      cy.submitTask('transition.cancel');
    });

    it('adds its actions to the transitions of the included workflow', () => {
      cy.visit(`/administrator/index.php?option=com_workflow&task=transition.edit&id=${site.transitions['Publish [test]']}&workflow_id=${site.workflow}&extension=com_content.article`);
      cy.get('#jform_options_category_id').should('exist');
      cy.get('#jform_options_category_choose_groups').should('exist');
      cy.get('#jform_options_category_id').invoke('val').should('eq', String(site.categories.Published));
      cy.submitTask('transition.cancel');
    });
  });
});
