<?php
/**
 * Elementor Free & Pro native widget reading from gimmefive_review CPT.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

class GimmeFive_Elementor_Widget extends Widget_Base {

	/**
	 * Return unique Elementor widget slug.
	 */
	public function get_name(): string {
		return 'gimmefive_google_reviews';
	}

	/**
	 * Return widget label shown in Elementor panel.
	 */
	public function get_title(): string {
		return __( 'Google Reviews (GimmeFive)', 'gimmefive' );
	}

	/**
	 * Return Elementor icon class.
	 */
	public function get_icon(): string {
		return 'eicon-rating';
	}

	/**
	 * Assign widget to the General category.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return array( 'general' );
	}

	/**
	 * Declare conditional frontend stylesheet dependency.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		return array( 'gimmefive-frontend' );
	}

	/**
	 * Declare conditional frontend script dependency.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'gimmefive-frontend' );
	}

	/**
	 * Register layout, filter, sort, Load More, and style controls with Global Design Default inheritance.
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'gf_content_section',
			array(
				'label' => __( 'Reviews Query & Layout', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''         => __( 'Use Global Design Default', 'gimmefive' ),
					'grid'     => __( 'Grid', 'gimmefive' ),
					'carousel' => __( 'Carousel (CSS Scroll Snap)', 'gimmefive' ),
					'list'     => __( 'List', 'gimmefive' ),
					'badge'    => __( 'Compact Rating Badge', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'     => __( 'Columns', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''  => __( 'Use Global Design Default', 'gimmefive' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'condition' => array(
					'layout!' => 'badge',
				),
			)
		);

		// Columns on tablets and phones: forced exactly, so they win over the automatic shrinking in small boxes.
		$column_choices = array(
			''  => __( 'Automatic', 'gimmefive' ),
			'1' => '1',
			'2' => '2',
			'3' => '3',
			'4' => '4',
		);
		$this->add_control(
			'gf_columns_tablet',
			array(
				'label'       => __( 'Columns on tablets', 'gimmefive' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => $column_choices,
				'description' => __( 'Automatic fits the cards to the space they have.', 'gimmefive' ),
				'selectors'   => array(
					'(tablet){{WRAPPER}} .gf-wrap.gf-layout-grid .gf-items' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));',
					'(tablet){{WRAPPER}} .gf-wrap .gf-track .gf-card'       => 'flex: 0 0 calc((100% - ({{VALUE}} - 1) * var(--gf-gap, 16px)) / {{VALUE}});',
				),
				'condition'   => array(
					'layout!' => array( 'badge', 'list' ),
				),
			)
		);
		$this->add_control(
			'gf_columns_mobile',
			array(
				'label'     => __( 'Columns on phones', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => $column_choices,
				'selectors' => array(
					'(mobile){{WRAPPER}} .gf-wrap.gf-layout-grid .gf-items' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));',
					'(mobile){{WRAPPER}} .gf-wrap .gf-track .gf-card'       => 'flex: 0 0 calc((100% - ({{VALUE}} - 1) * var(--gf-gap, 16px)) / {{VALUE}});',
				),
				'condition' => array(
					'layout!' => array( 'badge', 'list' ),
				),
			)
		);

		$this->add_control(
			'min_rating',
			array(
				'label'   => __( 'Minimum Star Rating', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1',
				'options' => array(
					'1' => __( 'All (1+ Stars)', 'gimmefive' ),
					'3' => __( '3+ Stars', 'gimmefive' ),
					'4' => __( '4+ Stars', 'gimmefive' ),
					'5' => __( '5 Stars Only', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'sort',
			array(
				'label'   => __( 'Sort Order', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'newest',
				'options' => array(
					'newest'  => __( 'Newest First', 'gimmefive' ),
					'highest' => __( 'Highest Rated', 'gimmefive' ),
					'random'  => __( 'Random', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Max Reviews to Show', 'gimmefive' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 50,
				'default' => 6,
			)
		);

		$this->add_control(
			'load_more',
			array(
				'label'        => __( 'Enable Load More Button', 'gimmefive' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'gimmefive' ),
				'label_off'    => __( 'No', 'gimmefive' ),
				'return_value' => '1',
				'default'      => '',
				'description'  => __( 'Available for Grid & List layouts when Sort is not Random.', 'gimmefive' ),
				'condition'    => array(
					'layout!' => array( 'carousel', 'badge' ),
					'sort!'   => 'random',
				),
			)
		);

		$this->add_control(
			'keyword',
			array(
				'label'       => __( 'Keyword Filter', 'gimmefive' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'e.g. friendly, fast', 'gimmefive' ),
			)
		);

		$this->add_control(
			'show_avatars',
			array(
				'label'   => __( 'Show Reviewer Avatars', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''  => __( 'Use Global Design Default', 'gimmefive' ),
					'1' => __( 'Show', 'gimmefive' ),
					'0' => __( 'Hide', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'show_header',
			array(
				'label'   => __( 'Show Summary Header', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''  => __( 'Use Global Design Default (Show)', 'gimmefive' ),
					'1' => __( 'Show', 'gimmefive' ),
					'0' => __( 'Hide', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'excerpt_limit',
			array(
				'label'       => __( 'Excerpt Length (0 = Full)', 'gimmefive' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 1000,
				'default'     => '',
				'placeholder' => __( 'Global Default', 'gimmefive' ),
				'description' => __( 'Leave blank to use Frontend Design & SEO default.', 'gimmefive' ),
			)
		);

		// Choose how each review date is shown.
		$this->add_control(
			'dates',
			array(
				'label'   => __( 'Review dates', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''       => __( 'Use Global Design Default', 'gimmefive' ),
					'google' => __( 'Like Google (2 months ago)', 'gimmefive' ),
					'exact'  => __( 'Exact date', 'gimmefive' ),
					'hide'   => __( 'Hide dates', 'gimmefive' ),
				),
			)
		);

		// Bare markup prints plain HTML with the gf-* classes and no plugin CSS, so it can be styled in Elementor or with AI.
		$this->add_control(
			'markup',
			array(
				'label'       => __( 'Markup', 'gimmefive' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''     => __( 'Styled (plugin CSS)', 'gimmefive' ),
					'bare' => __( 'Bare HTML (no plugin CSS)', 'gimmefive' ),
				),
				'description' => __( 'Bare HTML keeps the gf-* class names but loads no plugin styles. The Style tab controls do not apply in this mode.', 'gimmefive' ),
			)
		);

		// Review filters, pinning and carousel dots; "Use Global Design Default" follows the Design tab.
		$inherit_options = array(
			''  => __( 'Use Global Design Default', 'gimmefive' ),
			'1' => __( 'Yes', 'gimmefive' ),
			'0' => __( 'No', 'gimmefive' ),
		);
		$this->add_control(
			'hide_empty',
			array(
				'label'     => __( 'Hide reviews with no text', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => $inherit_options,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'min_length',
			array(
				'label'       => __( 'Hide reviews shorter than (characters)', 'gimmefive' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 500,
				'default'     => '',
				'placeholder' => __( 'Global default', 'gimmefive' ),
			)
		);
		$this->add_control(
			'pinned_first',
			array(
				'label'   => __( 'Show pinned reviews first', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => $inherit_options,
			)
		);
		$this->add_control(
			'dots',
			array(
				'label'     => __( 'Carousel dots and counter', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => $inherit_options,
				'condition' => array(
					'layout' => 'carousel',
				),
			)
		);
		// Rating breakdown bars under the summary bar; empty follows the Design tab.
		$this->add_control(
			'breakdown',
			array(
				'label'     => __( 'Rating breakdown bars', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => $inherit_options,
				'condition' => array(
					'layout!' => 'badge',
				),
			)
		);
		// Rating box alignment: text left with the button right, or both in the middle; empty follows the Design tab.
		$this->add_control(
			'bar_align',
			array(
				'label'     => __( 'Rating box alignment', 'gimmefive' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => __( 'Use Global Design Default', 'gimmefive' ),
					'split'  => __( 'Text left, button right', 'gimmefive' ),
					'center' => __( 'All centered', 'gimmefive' ),
				),
				'condition' => array(
					'layout!' => 'badge',
				),
			)
		);
		// "View on Google Maps" link under the reviews; empty follows the Design tab.
		$this->add_control(
			'maps_link',
			array(
				'label'   => __( 'Show "View on Google Maps"', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => $inherit_options,
			)
		);
		// Mark the keyword inside the review text; only useful when a keyword filter is set.
		$this->add_control(
			'highlight',
			array(
				'label'        => __( 'Highlight the keyword in reviews', 'gimmefive' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => '1',
				'condition'    => array(
					'keyword!' => '',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'gf_style_section',
			array(
				'label' => __( 'Appearance', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Theme', 'gimmefive' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''      => __( 'Use Global Design Default', 'gimmefive' ),
					'light' => __( 'Light', 'gimmefive' ),
					'dark'  => __( 'Dark', 'gimmefive' ),
					'auto'  => __( 'Auto (follows the visitor\'s device)', 'gimmefive' ),
				),
			)
		);

		$this->add_control(
			'star_color',
			array(
				'label' => __( 'Star Color', 'gimmefive' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label' => __( 'Button / Accent Color', 'gimmefive' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'card_bg_color',
			array(
				'label' => __( 'Card Background', 'gimmefive' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'border_radius',
			array(
				'label' => __( 'Card Border Radius (px)', 'gimmefive' ),
				'type'  => Controls_Manager::NUMBER,
				'min'   => 0,
				'max'   => 32,
			)
		);

		$this->end_controls_section();

		// Styles the whole block box: background, padding, border, radius and shadow.
		$this->start_controls_section(
			's_block',
			array(
				'label' => __( 'Block', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Block background colour or gradient.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_block_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .gf-wrap',
			)
		);

		// Space inside the block box.
		$this->add_responsive_control(
			's_block_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-wrap' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Block border style, width and colour.
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 's_block_border',
				'selector' => '{{WRAPPER}} .gf-wrap',
			)
		);

		// Rounded corners of the block box.
		$this->add_responsive_control(
			's_block_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Drop shadow behind the block box.
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 's_block_shadow',
				'selector' => '{{WRAPPER}} .gf-wrap',
			)
		);

		$this->end_controls_section();

		// Styles each review card: spacing, padding, background, border, radius and shadow.
		$this->start_controls_section(
			's_card',
			array(
				'label' => __( 'Cards', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Space between cards in grid and carousel layouts.
		$this->add_responsive_control(
			's_card_gap',
			array(
				'label'      => __( 'Gap Between Cards', 'gimmefive' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array(
					// --gf-gap lets the carousel card widths follow the same gap.
					'{{WRAPPER}} .gf-items, {{WRAPPER}} .gf-track' => 'gap: {{SIZE}}{{UNIT}}; --gf-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		// Space inside each card.
		$this->add_responsive_control(
			's_card_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Normal and hover looks for the cards.
		$this->start_controls_tabs( 's_card_tabs' );

		$this->start_controls_tab(
			's_card_normal',
			array(
				'label' => __( 'Normal', 'gimmefive' ),
			)
		);

		// Card background colour in the normal state.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_card_bg',
				'types'    => array( 'classic' ),
				'selector' => '{{WRAPPER}} .gf-card',
			)
		);

		// Card border in the normal state.
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 's_card_border',
				'selector' => '{{WRAPPER}} .gf-card',
			)
		);

		// Card shadow in the normal state.
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 's_card_shadow',
				'selector' => '{{WRAPPER}} .gf-card',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			's_card_hover',
			array(
				'label' => __( 'Hover', 'gimmefive' ),
			)
		);

		// Card background colour on hover.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_card_bg_hover',
				'types'    => array( 'classic' ),
				'selector' => '{{WRAPPER}} .gf-card:hover',
			)
		);

		// Card border on hover.
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 's_card_border_hover',
				'selector' => '{{WRAPPER}} .gf-card:hover',
			)
		);

		// Card shadow on hover.
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 's_card_shadow_hover',
				'selector' => '{{WRAPPER}} .gf-card:hover',
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		// Rounded corners of each card.
		$this->add_responsive_control(
			's_card_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the reviewer name text.
		$this->start_controls_section(
			's_author',
			array(
				'label' => __( 'Author Name', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Font style of the reviewer name.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_author_typography',
				'selector' => '{{WRAPPER}} .gf-author-name',
			)
		);

		// Colour of the reviewer name.
		$this->add_control(
			's_author_color',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-author-name' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the review body text and its read more link.
		$this->start_controls_section(
			's_text',
			array(
				'label' => __( 'Review Text', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Font style of the review text.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_text_typography',
				'selector' => '{{WRAPPER}} .gf-review-text',
			)
		);

		// Colour of the review text.
		$this->add_control(
			's_text_color',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-review-text' => 'color: {{VALUE}};',
				),
			)
		);

		// Colour of the read more link.
		$this->add_control(
			's_text_more_color',
			array(
				'label'     => __( 'Read More Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-read-more' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the review date text.
		$this->start_controls_section(
			's_date',
			array(
				'label' => __( 'Date', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Font style of the review date.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_date_typography',
				'selector' => '{{WRAPPER}} .gf-review-date',
			)
		);

		// Colour of the review date.
		$this->add_control(
			's_date_color',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-review-date' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the star icons: size and spacing.
		$this->start_controls_section(
			's_stars',
			array(
				'label' => __( 'Stars', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Width and height of each star icon.
		$this->add_responsive_control(
			's_stars_size',
			array(
				'label'      => __( 'Star Size', 'gimmefive' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array(
					// Direct children only: the inner svg of a part-filled star does the clipping and must keep its size.
					'{{WRAPPER}} .gf-stars > svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		// Space between the star icons.
		$this->add_responsive_control(
			's_stars_gap',
			array(
				'label'      => __( 'Gap Between Stars', 'gimmefive' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .gf-stars' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the owner reply box and its label.
		$this->start_controls_section(
			's_reply',
			array(
				'label' => __( 'Owner Reply', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Owner reply box background colour.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_reply_bg',
				'types'    => array( 'classic' ),
				'selector' => '{{WRAPPER}} .gf-owner-reply',
			)
		);

		// Font style of the owner reply text.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_reply_typography',
				'selector' => '{{WRAPPER}} .gf-owner-reply p',
			)
		);

		// Colour of the owner reply text.
		$this->add_control(
			's_reply_color',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-owner-reply p' => 'color: {{VALUE}};',
				),
			)
		);

		// Colour of the owner reply label.
		$this->add_control(
			's_reply_label_color',
			array(
				'label'     => __( 'Label Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-owner-reply-label' => 'color: {{VALUE}};',
				),
			)
		);

		// Rounded corners of the owner reply box.
		$this->add_responsive_control(
			's_reply_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-owner-reply' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Space inside the owner reply box.
		$this->add_responsive_control(
			's_reply_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-owner-reply' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the summary bar and its score and total text.
		$this->start_controls_section(
			's_summary',
			array(
				'label' => __( 'Summary Bar', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Summary bar background colour.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_summary_bg',
				'types'    => array( 'classic' ),
				'selector' => '{{WRAPPER}} .gf-summary-bar',
			)
		);

		// Space inside the summary bar.
		$this->add_responsive_control(
			's_summary_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-summary-bar' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Rounded corners of the summary bar.
		$this->add_responsive_control(
			's_summary_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-summary-bar' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Font style of the summary score.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_summary_typography',
				'selector' => '{{WRAPPER}} .gf-summary-score',
			)
		);

		// Colour of the summary score.
		$this->add_control(
			's_summary_color',
			array(
				'label'     => __( 'Score Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-summary-score' => 'color: {{VALUE}};',
				),
			)
		);

		// Colour of the summary total text.
		$this->add_control(
			's_summary_total_color',
			array(
				'label'     => __( 'Total Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-summary-total' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the call to action and load more buttons.
		$this->start_controls_section(
			's_btn',
			array(
				'label' => __( 'Buttons', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Font style of both buttons.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 's_btn_typography',
				'selector' => '{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn',
			)
		);

		// Normal and hover looks for both buttons.
		$this->start_controls_tabs( 's_btn_tabs' );

		$this->start_controls_tab(
			's_btn_normal',
			array(
				'label' => __( 'Normal', 'gimmefive' ),
			)
		);

		// Button text colour in the normal state.
		$this->add_control(
			's_btn_text_color',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					// The variable reaches the CTA button, whose colour is locked with !important against themes.
					'{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn' => 'color: {{VALUE}}; --gf-btn-text: {{VALUE}};',
				),
			)
		);

		// Button background colour in the normal state.
		$this->add_control(
			's_btn_bg_color',
			array(
				'label'     => __( 'Background Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn' => 'background: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			's_btn_hover',
			array(
				'label' => __( 'Hover', 'gimmefive' ),
			)
		);

		// Button text colour on hover.
		$this->add_control(
			's_btn_text_color_hover',
			array(
				'label'     => __( 'Text Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					// The hover variable is set on the button itself, so the locked CTA colour follows it on hover.
					'{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn' => '--gf-btn-text-hover: {{VALUE}};',
					'{{WRAPPER}} .gf-cta-btn:hover, {{WRAPPER}} .gf-load-more-btn:hover' => 'color: {{VALUE}};',
				),
			)
		);

		// Button background colour on hover.
		$this->add_control(
			's_btn_bg_color_hover',
			array(
				'label'     => __( 'Background Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-cta-btn:hover, {{WRAPPER}} .gf-load-more-btn:hover' => 'background: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		// Rounded corners of both buttons.
		$this->add_responsive_control(
			's_btn_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Space inside both buttons.
		$this->add_responsive_control(
			's_btn_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-cta-btn, {{WRAPPER}} .gf-load-more-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the carousel arrow buttons.
		$this->start_controls_section(
			's_nav',
			array(
				'label' => __( 'Carousel Arrows', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Arrow icon colour in the normal state.
		$this->add_control(
			's_nav_icon_color',
			array(
				'label'     => __( 'Icon Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-nav-btn' => 'color: {{VALUE}};',
				),
			)
		);

		// Arrow background colour in the normal state.
		$this->add_control(
			's_nav_bg_color',
			array(
				'label'     => __( 'Background Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-nav-btn' => 'background: {{VALUE}};',
				),
			)
		);

		// Width and height of each arrow button.
		$this->add_responsive_control(
			's_nav_size',
			array(
				'label'      => __( 'Arrow Size', 'gimmefive' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 64,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .gf-nav-btn' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		// Arrow icon colour on hover.
		$this->add_control(
			's_nav_icon_color_hover',
			array(
				'label'     => __( 'Hover Icon Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-nav-btn:hover' => 'color: {{VALUE}};',
				),
			)
		);

		// Arrow background colour on hover.
		$this->add_control(
			's_nav_bg_hover',
			array(
				'label'     => __( 'Hover Background Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-nav-btn:hover' => 'background: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Styles the compact rating badge card.
		$this->start_controls_section(
			's_badge',
			array(
				'label' => __( 'Compact Badge', 'gimmefive' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// Badge card background colour.
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 's_badge_bg',
				'types'    => array( 'classic' ),
				'selector' => '{{WRAPPER}} .gf-badge-card',
			)
		);

		// Rounded corners of the badge card.
		$this->add_responsive_control(
			's_badge_radius',
			array(
				'label'      => __( 'Border Radius', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-badge-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Space inside the badge card.
		$this->add_responsive_control(
			's_badge_padding',
			array(
				'label'      => __( 'Padding', 'gimmefive' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .gf-badge-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		// Colour of the badge title text.
		$this->add_control(
			's_badge_title_color',
			array(
				'label'     => __( 'Title Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-badge-title' => 'color: {{VALUE}};',
				),
			)
		);

		// Colour of the badge review count.
		$this->add_control(
			's_badge_count_color',
			array(
				'label'     => __( 'Count Color', 'gimmefive' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .gf-badge-count' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget HTML using the shared GimmeFive_Renderer.
	 */
	protected function render(): void {
		$s    = $this->get_settings_for_display();
		$atts = array(
			'min_rating' => absint( $s['min_rating'] ?? 1 ),
			'limit'      => absint( $s['limit'] ?? 6 ),
			'sort'       => (string) ( $s['sort'] ?? 'newest' ),
			'load_more'  => '1' === (string) ( $s['load_more'] ?? '' ) ? '1' : '0',
			'keyword'    => (string) ( $s['keyword'] ?? '' ),
		);

		foreach ( array( 'layout', 'columns', 'theme', 'star_color', 'accent_color', 'card_bg_color', 'border_radius' ) as $opt_key ) {
			if ( isset( $s[ $opt_key ] ) && '' !== (string) $s[ $opt_key ] ) {
				$atts[ $opt_key ] = $s[ $opt_key ];
			}
		}

		if ( isset( $s['excerpt_limit'] ) && '' !== (string) $s['excerpt_limit'] ) {
			$atts['excerpt_limit'] = absint( $s['excerpt_limit'] );
		}

		foreach ( array( 'show_avatars', 'show_header' ) as $bool_key ) {
			if ( isset( $s[ $bool_key ] ) && '' !== (string) $s[ $bool_key ] ) {
				$atts[ $bool_key ] = in_array( (string) $s[ $bool_key ], array( '1', 'yes', 'true' ), true );
			}
		}

		if ( isset( $s['dates'] ) && '' !== (string) $s['dates'] ) {
			$atts['dates'] = (string) $s['dates'];
		}

		// Filters, pinning and dots: only passed on when set, so empty values follow the Design tab.
		foreach ( array( 'hide_empty', 'min_length', 'pinned_first', 'dots', 'breakdown', 'bar_align', 'maps_link', 'highlight' ) as $opt_key ) {
			if ( isset( $s[ $opt_key ] ) && '' !== (string) $s[ $opt_key ] ) {
				$atts[ $opt_key ] = (string) $s[ $opt_key ];
			}
		}

		// Pass the markup mode through; the renderer treats anything but "bare" as styled.
		if ( 'bare' === (string) ( $s['markup'] ?? '' ) ) {
			$atts['markup'] = 'bare';
		}

		echo GimmeFive_Renderer::render( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
